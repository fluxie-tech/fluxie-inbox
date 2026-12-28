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
use App\Settings\SettingStore;
use App\Settings\UpdateSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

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
        UpdateSettings::reportRunning('worker', '0.2.0');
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
            'data' => ['kind' => 'update', 'state' => 'available', 'version' => $v],
        ])])->all();
    }

    public function test_concluir_marca_como_lido_o_aviso_da_versao_instalada(): void
    {
        $admin = User::factory()->admin()->create();
        $notices = $this->bellNotices($admin, '0.2.0', '0.3.0');
        $failed = $admin->notifications()->create(['id' => (string) Str::uuid(), 'type' => UpdateFinished::class, 'data' => ['state' => 'falhou', 'version' => '0.2.0']]);
        $this->update->update(['to_version' => 'v0.2.0']);
        $this->at(UpdateStatus::Reiniciando, 1);
        config(['fluxie.version' => '0.2.0']);

        $this->watch();

        $this->assertNotNull($notices['0.2.0']->refresh()->read_at);
        $this->assertNull($notices['0.3.0']->refresh()->read_at);
        $this->assertNull($failed->refresh()->read_at);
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

    public function test_so_conclui_quando_o_worker_tambem_esta_na_versao_nova(): void
    {
        UpdateSettings::reportRunning('worker', '0.1.0');
        config(['fluxie.version' => '0.2.0']);
        $this->at(UpdateStatus::Reiniciando, 5);
        $this->assertSame(UpdateStatus::Reiniciando, $this->watch()->status);

        UpdateSettings::reportRunning('worker', '0.2.0');
        $this->assertSame(UpdateStatus::Concluida, $this->watch()->status);
    }

    /** @return array<string, array{string, string, array{int, mixed}}> versão do scheduler, contêiner que se apresentou e resposta do Coolify */
    public static function sistemaPelaMetade(): array
    {
        return [
            'worker nunca se apresentou' => ['0.2.0', 'ninguém', [200, ['message' => 'ok']]],
            // O app novo já migrou o banco: devolver deixaria código velho sobre o esquema novo.
            'só o app trocou' => ['0.1.0', 'app', [200, ['message' => 'ok']]],
            'Coolify recusa o reinício' => ['0.2.0', 'ninguém', [422, ['message' => 'não']]],
        ];
    }

    /** @param  array{int, mixed}  $restart */
    #[DataProvider('sistemaPelaMetade')]
    public function test_sistema_pela_metade_reinicia_tudo_uma_vez_e_so_depois_falha(string $scheduler, string $reported, array $restart): void
    {
        SettingStore::forget('update.running.worker');
        UpdateSettings::reportRunning($reported, '0.2.0');
        config(['fluxie.version' => $scheduler]);
        $this->world['restart'] = $restart;

        $this->at(UpdateStatus::Reiniciando, 11);
        $this->assertSame(UpdateStatus::Reiniciando, $this->watch()->status);
        $this->assertSame([self::PANEL.'/svc123/restart?latest=true'], array_map(fn (Request $r): string => $r->url(), $this->writes()));
        $this->assertSame(UpdateStatus::Reiniciando, $this->watch()->status);
        $this->assertNoCoolifyWrites();

        $this->at(UpdateStatus::Reiniciando, 21);
        $update = $this->watch();
        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertStringContainsString('Pull Latest Images & Restart', (string) $update->message);
        $this->assertNoCoolifyWrites();
    }

    public function test_devolver_recria_o_app_anterior(): void
    {
        $this->at(UpdateStatus::Reiniciando, 11);

        $this->assertSame(UpdateStatus::Revertida, $this->watch()->status);
        $writes = $this->writes();
        $this->assertSame(self::PANEL.'/svc123/applications/uuid-app/start?latest=true', end($writes)->url());
    }

    /** @return array<string, array{array<string, mixed>, UpdateStatus}> */
    public static function devolucaoSemRecriarOApp(): array
    {
        return [
            'Coolify cai depois de gravar a devolução' => [['deploy' => [500, ['message' => 'x']]], UpdateStatus::Revertida],
            'a devolução não gravou: recriar subiria a versão que falhou' => [['service_patch' => [500, ['message' => 'x']]], UpdateStatus::Falhou],
        ];
    }

    /** @param  array<string, mixed>  $world */
    #[DataProvider('devolucaoSemRecriarOApp')]
    public function test_falha_ao_recriar_o_app_anterior_nao_derruba_o_vigia_nem_muda_o_resultado(array $world, UpdateStatus $expected): void
    {
        $this->world = $world;
        $this->at(UpdateStatus::Reiniciando, 11);

        $this->assertSame($expected, $this->watch()->status);
        $deploys = array_filter($this->writes(), fn (Request $r): bool => str_contains($r->url(), '/applications/'));
        $this->assertCount($expected === UpdateStatus::Revertida ? 1 : 0, $deploys);
    }

    public function test_reiniciando_ha_mais_de_10_minutos_com_a_versao_origem_devolve(): void
    {
        $admin = User::factory()->admin()->create();
        $notices = $this->bellNotices($admin, '0.2.0');
        $this->at(UpdateStatus::Reiniciando, 11);

        $update = $this->watch();

        $this->assertSame(UpdateStatus::Revertida, $update->status);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::UpdateReverted->value)->count());
        $bodies = array_map(fn (Request $r): array => $r->data(), $this->writes());
        $this->assertSame(self::CURRENT_COMPOSE, base64_decode($bodies[0]['docker_compose_raw']));
        $this->assertSame('0.1.0', $bodies[1]['value']);
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '/restart') || $r->method() === 'DELETE');
        $this->assertNull($notices['0.2.0']->refresh()->read_at);
        Notification::assertSentToTimes($admin, UpdateFinished::class, 1);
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
            'backup com 20 min segue' => [UpdateStatus::Backup, 1200, UpdateStatus::Backup, '0.1.0'],
            'backup com 21 min fecha' => [UpdateStatus::Backup, 1260, UpdateStatus::Falhou, '0.1.0'],
            'aplicando com 5 min segue' => [UpdateStatus::Aplicando, 300, UpdateStatus::Aplicando, '0.1.0'],
            'reiniciando com 10 min segue' => [UpdateStatus::Reiniciando, 600, UpdateStatus::Reiniciando, '0.1.0'],
            'reiniciando desconhecido com 60 min segue' => [UpdateStatus::Reiniciando, 3600, UpdateStatus::Reiniciando, '0.9.9'],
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
