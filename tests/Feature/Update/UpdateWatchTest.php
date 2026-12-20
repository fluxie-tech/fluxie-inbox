<?php

namespace Tests\Feature\Update;

use App\Enums\AuditAction;
use App\Enums\UpdateStatus;
use App\Models\AuditLog;
use App\Models\SystemUpdate;
use App\Models\User;
use App\Notifications\NewVersionAvailable;
use App\Notifications\UpdateFinished;
use App\Services\Update\OpenUpdate;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

use function array_map;
use function base64_decode;
use function str_contains;

class UpdateWatchTest extends TestCase
{
    use FakesUpdateWorld;
    use RefreshDatabase;

    private SystemUpdate $update;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->prepareUpdateSettings(); // versão rodando = 0.1.0
        $this->update = OpenUpdate::start(null, '0.1.0', '0.2.0') ?? throw new RuntimeException('trava');
    }

    private function at(UpdateStatus $status, int $minutesAgo): void
    {
        $this->update->update(['status' => $status, 'step_at' => now()->subMinutes($minutesAgo), 'previous_compose' => self::CURRENT_COMPOSE, 'previous_version' => '0.1.0']);
    }

    private function watch(): SystemUpdate
    {
        $this->fakeWorld();
        $this->artisan('app:update-watch')->assertSuccessful();

        return $this->update->refresh();
    }

    /** @return array<string, DatabaseNotification> aviso por versão; o `Notification::fake` do setUp não grava no banco */
    private function bellNotices(User $admin, string ...$versions): array
    {
        return collect($versions)->mapWithKeys(fn (string $v): array => [$v => $admin->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => NewVersionAvailable::class,
            'data' => ['kind' => 'update', 'level' => 'info', 'state' => 'available', 'version' => $v],
        ])])->all();
    }

    public function test_concluir_marca_como_lido_o_aviso_da_versao_instalada(): void
    {
        $admin = User::factory()->admin()->create();
        $notices = $this->bellNotices($admin, '0.2.0', '0.3.0');
        $this->update->update(['to_version' => 'v0.2.0']);
        $this->at(UpdateStatus::Reiniciando, 1);
        config(['fluxie.version' => '0.2.0']);

        $this->watch();

        $this->assertNotNull($notices['0.2.0']->refresh()->read_at);
        $this->assertNull($notices['0.3.0']->refresh()->read_at);
    }

    public function test_devolver_nao_marca_o_aviso(): void
    {
        $admin = User::factory()->admin()->create();
        $notices = $this->bellNotices($admin, '0.2.0');
        $this->at(UpdateStatus::Reiniciando, 11);

        $this->assertSame(UpdateStatus::Revertida, $this->watch()->status);

        $this->assertNull($notices['0.2.0']->refresh()->read_at);
    }

    public function test_reiniciando_com_a_versao_destino_conclui_audita_e_avisa(): void
    {
        $admin = User::factory()->admin()->create();
        $this->at(UpdateStatus::Reiniciando, 1);
        config(['fluxie.version' => '0.2.0']);

        $update = $this->watch();

        $this->assertSame(UpdateStatus::Concluida, $update->status);
        $this->assertNotNull($update->finished_at);
        $this->assertSame('0.2.0', AuditLog::query()->where('action', AuditAction::UpdateSucceeded->value)->firstOrFail()->subject);
        Notification::assertSentToTimes($admin, UpdateFinished::class, 1);
        $this->assertNotNull($update->notified_at);
    }

    public function test_versao_destino_com_migracao_pendente_nao_conclui(): void
    {
        $this->at(UpdateStatus::Reiniciando, 1);
        config(['fluxie.version' => '0.2.0']);
        DB::table('migrations')->orderByDesc('id')->limit(1)->delete();

        $this->assertSame(UpdateStatus::Reiniciando, $this->watch()->status);
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::UpdateSucceeded->value)->count());
    }

    public function test_reiniciando_recente_com_a_versao_origem_segue_aberto(): void
    {
        $this->at(UpdateStatus::Reiniciando, 9);

        $this->assertSame(UpdateStatus::Reiniciando, $this->watch()->status);
        $this->assertSame([], $this->writes());
    }

    public function test_reiniciando_ha_mais_de_10_minutos_com_a_versao_origem_devolve(): void
    {
        $admin = User::factory()->admin()->create();
        $this->at(UpdateStatus::Reiniciando, 11);

        $update = $this->watch();

        $this->assertSame(UpdateStatus::Revertida, $update->status);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::UpdateReverted->value)->count());
        $bodies = array_map(fn (Request $r): array => $r->data(), $this->writes());
        $this->assertSame(self::CURRENT_COMPOSE, base64_decode($bodies[0]['docker_compose_raw']));
        $this->assertSame('0.1.0', $bodies[1]['value']);
        Notification::assertSentToTimes($admin, UpdateFinished::class, 1);
    }

    /** @return array<string, array{UpdateStatus, int, UpdateStatus}> */
    public static function parados(): array
    {
        return [
            'conferindo parado' => [UpdateStatus::Conferindo, 21, UpdateStatus::Falhou],
            'backup parado' => [UpdateStatus::Backup, 21, UpdateStatus::Falhou],
            'conferindo recente' => [UpdateStatus::Conferindo, 19, UpdateStatus::Conferindo],
            'aplicando parado' => [UpdateStatus::Aplicando, 6, UpdateStatus::Revertida],
            'aplicando recente' => [UpdateStatus::Aplicando, 4, UpdateStatus::Aplicando],
        ];
    }

    #[DataProvider('parados')]
    public function test_estados_parados_fecham_so_depois_do_prazo(UpdateStatus $from, int $minutes, UpdateStatus $expected): void
    {
        $this->at($from, $minutes);

        $this->assertSame($expected, $this->watch()->status);
    }

    public function test_conferindo_parado_nao_toca_no_coolify(): void
    {
        $this->at(UpdateStatus::Conferindo, 21);
        $this->watch();

        $this->assertSame([], $this->writes());
    }

    public function test_devolucao_que_falha_fica_falhou_com_o_link_da_recuperacao_e_avisa(): void
    {
        $admin = User::factory()->admin()->create();
        $this->at(UpdateStatus::Aplicando, 6);
        $this->world['service_patch'] = [500, ['message' => 'quebrou']];

        $update = $this->watch();

        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertStringContainsString('docs/deploy.md', (string) $update->message);
        Notification::assertSentToTimes($admin, UpdateFinished::class, 1);
    }

    public function test_alerta_sai_uma_vez_so_em_duas_rodadas(): void
    {
        $admin = User::factory()->admin()->create();
        $this->at(UpdateStatus::Reiniciando, 1);
        config(['fluxie.version' => '0.2.0']);

        $this->watch();
        $this->watch();

        Notification::assertSentToTimes($admin, UpdateFinished::class, 1);
    }

    public function test_avisa_tambem_o_estado_final_fechado_por_outro_caminho(): void
    {
        $admin = User::factory()->admin()->create();
        $this->update->moveTo(UpdateStatus::Falhou, 'pré-voo falhou');

        $this->watch();

        Notification::assertSentTo($admin, UpdateFinished::class, fn (UpdateFinished $n): bool => $n->toArray($admin)['state'] === 'falhou');
    }

    public function test_envio_que_falha_nao_marca_e_tenta_de_novo_no_proximo_minuto(): void
    {
        $admin = User::factory()->admin()->create();
        $this->update->moveTo(UpdateStatus::Falhou, 'x');
        Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('fila fora'));

        $this->assertNull($this->watch()->notified_at);

        Notification::fake();
        $this->assertNotNull($this->watch()->notified_at);
        Notification::assertSentToTimes($admin, UpdateFinished::class, 1);
    }

    public function test_o_vigia_nunca_reinicia_nem_apaga(): void
    {
        $this->at(UpdateStatus::Reiniciando, 11);
        $this->watch();

        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '/restart') || $r->method() === 'DELETE');
    }

    public function test_estado_fechado_entregue_ao_vigia_falha_alto_e_nao_mexe_na_atualizacao(): void
    {
        $this->at(UpdateStatus::Reiniciando, 1);
        // Simula uma regressão de `open()`: a linha chega ao vigia já fechada.
        SystemUpdate::retrieved(fn (SystemUpdate $u) => $u->status = UpdateStatus::Concluida);
        $this->fakeWorld();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Estado fechado não é vigiado.');

        try {
            $this->artisan('app:update-watch');
        } finally {
            SystemUpdate::flushEventListeners();
            $this->assertSame(UpdateStatus::Reiniciando, $this->update->refresh()->status);
        }
    }

    public function test_sem_atualizacao_aberta_nao_faz_nada(): void
    {
        $this->update->moveTo(UpdateStatus::Concluida);
        $this->update->update(['notified_at' => now()]);

        $this->watch();
        Http::assertNothingSent();
    }

    public function test_o_comando_roda_a_cada_minuto_sem_sobreposicao(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e): bool => str_contains($e->command, 'app:update-watch'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_aplicando_devolvido_pelo_vigia_audita_a_reversao(): void
    {
        $this->at(UpdateStatus::Aplicando, 6);

        $this->assertSame(UpdateStatus::Revertida, $this->watch()->status);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::UpdateReverted->value)->count());
    }

    public function test_reiniciando_ha_mais_de_60_minutos_com_migracao_pendente_falha_sem_tocar_no_coolify(): void
    {
        $this->at(UpdateStatus::Reiniciando, 61);
        config(['fluxie.version' => '0.2.0']);
        DB::table('migrations')->orderByDesc('id')->limit(1)->delete();

        $update = $this->watch();

        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertStringContainsString('docs/deploy.md', (string) $update->message);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::UpdateFailed->value)->count());
        Http::assertNothingSent();
    }

    public function test_reiniciando_ha_mais_de_60_minutos_com_versao_desconhecida_falha_sem_tocar_no_coolify(): void
    {
        $this->at(UpdateStatus::Reiniciando, 61);
        config(['fluxie.version' => '0.9.9']);

        $this->assertSame(UpdateStatus::Falhou, $this->watch()->status);
        Http::assertNothingSent();
    }

    public function test_reiniciando_com_versao_desconhecida_antes_de_60_minutos_segue_aberto(): void
    {
        $this->at(UpdateStatus::Reiniciando, 59);
        config(['fluxie.version' => '0.9.9']);

        $this->assertSame(UpdateStatus::Reiniciando, $this->watch()->status);
    }

    public function test_broadcast_que_falha_nao_duplica_o_alerta_no_sino(): void
    {
        Notification::swap(new ChannelManager(app())); // envio de verdade: o sino é a linha no banco
        $admin = User::factory()->admin()->create();
        $this->update->moveTo(UpdateStatus::Falhou, 'x');
        Event::listen(BroadcastNotificationCreated::class, fn () => throw new RuntimeException('reverb fora'));

        $this->assertNull($this->watch()->notified_at); // a linha do sino já existe, o broadcast caiu
        $this->assertNotNull($this->watch()->notified_at); // quem já tem a linha não recebe outra

        $this->assertSame(1, $admin->notifications()->count());
    }

    public function test_revertida_que_vira_falhou_avisa_de_novo_no_sino_uma_vez(): void
    {
        Notification::swap(new ChannelManager(app())); // envio de verdade: o sino é a linha no banco
        $admin = User::factory()->admin()->create();
        $this->update->moveTo(UpdateStatus::Revertida, 'devolvida pelo vigia');
        $this->watch();

        // O job não conseguiu desfazer a gravação: como no ApplyUpdate::restoreWrites, a linha vira `falhou` e o aviso volta a valer.
        $this->update->moveTo(UpdateStatus::Falhou, 'não foi possível regravar');
        $this->update->update(['notified_at' => null]);
        $this->assertNotNull($this->watch()->notified_at);
        $this->watch();

        $states = $admin->notifications()->get()->map(fn ($n): mixed => $n->data['state'])->sort()->values()->all();
        $this->assertSame(['falhou', 'revertida'], $states);
    }

    /** @return array<string, array{UpdateStatus, int, UpdateStatus, string}> segundos desde o último passo */
    public static function fronteiras(): array
    {
        return [
            'conferindo com 20 min exatos segue' => [UpdateStatus::Conferindo, 1200, UpdateStatus::Conferindo, '0.1.0'],
            'backup com 20 min e 59 s segue' => [UpdateStatus::Backup, 1259, UpdateStatus::Backup, '0.1.0'],
            'conferindo com 21 min fecha' => [UpdateStatus::Conferindo, 1260, UpdateStatus::Falhou, '0.1.0'],
            'aplicando com 5 min exatos segue' => [UpdateStatus::Aplicando, 300, UpdateStatus::Aplicando, '0.1.0'],
            'aplicando com 5 min e 59 s segue' => [UpdateStatus::Aplicando, 359, UpdateStatus::Aplicando, '0.1.0'],
            'aplicando com 6 min devolve' => [UpdateStatus::Aplicando, 360, UpdateStatus::Revertida, '0.1.0'],
            'reiniciando com 10 min exatos segue' => [UpdateStatus::Reiniciando, 600, UpdateStatus::Reiniciando, '0.1.0'],
            'reiniciando com 10 min e 59 s segue' => [UpdateStatus::Reiniciando, 659, UpdateStatus::Reiniciando, '0.1.0'],
            'reiniciando com 11 min devolve' => [UpdateStatus::Reiniciando, 660, UpdateStatus::Revertida, '0.1.0'],
            'reiniciando desconhecido com 60 min exatos segue' => [UpdateStatus::Reiniciando, 3600, UpdateStatus::Reiniciando, '0.9.9'],
            'reiniciando desconhecido com 60 min e 59 s segue' => [UpdateStatus::Reiniciando, 3659, UpdateStatus::Reiniciando, '0.9.9'],
            'reiniciando desconhecido com 61 min falha' => [UpdateStatus::Reiniciando, 3660, UpdateStatus::Falhou, '0.9.9'],
        ];
    }

    #[DataProvider('fronteiras')]
    public function test_o_prazo_conta_minutos_inteiros_e_so_vence_depois_do_limite(UpdateStatus $status, int $seconds, UpdateStatus $expected, string $running): void
    {
        $this->freezeTime();
        $this->update->update(['status' => $status, 'step_at' => now()->subSeconds($seconds), 'previous_compose' => self::CURRENT_COMPOSE, 'previous_version' => '0.1.0']);
        config(['fluxie.version' => $running]);

        $this->assertSame($expected, $this->watch()->status);
    }

    public function test_passo_sem_data_conta_como_parado_ha_muito_tempo(): void
    {
        $this->update->update(['status' => UpdateStatus::Conferindo, 'step_at' => null]);

        $this->assertSame(UpdateStatus::Falhou, $this->watch()->status);
    }

    public function test_passo_com_data_no_futuro_conta_a_distancia_sem_sinal(): void
    {
        $this->update->update(['status' => UpdateStatus::Conferindo, 'step_at' => now()->addMinutes(25)]);

        $this->assertSame(UpdateStatus::Falhou, $this->watch()->status);
    }

    public function test_a_versao_instalada_e_a_destino_se_comparam_sem_o_v_do_tag(): void
    {
        $this->at(UpdateStatus::Reiniciando, 1);
        config(['fluxie.version' => 'v0.2.0']);
        $this->update->update(['to_version' => '0.2.0']);

        $this->assertSame(UpdateStatus::Concluida, $this->watch()->status);
    }

    public function test_envio_que_falha_e_reportado_e_nao_impede_o_aviso_da_outra_atualizacao(): void
    {
        Exceptions::fake();
        User::factory()->admin()->create();
        $this->update->moveTo(UpdateStatus::Falhou, 'a');
        $second = OpenUpdate::start(null, '0.2.0', '0.3.0') ?? throw new RuntimeException('trava');
        $second->moveTo(UpdateStatus::Falhou, 'b');
        Notification::shouldReceive('send')->once()->ordered()->andThrow(new RuntimeException('fila fora'));
        Notification::shouldReceive('send')->once()->ordered();

        $this->watch();

        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'fila fora');
        $this->assertNull($this->update->refresh()->notified_at);
        $this->assertNotNull($second->refresh()->notified_at);
    }

    public function test_so_avisa_quem_ainda_nao_tem_a_linha_daquela_atualizacao_e_daquele_estado(): void
    {
        Notification::swap(new ChannelManager(app())); // envio de verdade: o sino é a linha no banco
        $admin = User::factory()->admin()->create();
        $this->update->moveTo(UpdateStatus::Falhou, 'x');
        $admin->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => UpdateFinished::class,
            'data' => ['update_id' => $this->update->id + 1000, 'state' => 'falhou'], // outra atualização: não vale como já avisado
        ]);

        $this->watch();

        $this->assertSame(2, $admin->notifications()->count());
    }
}
