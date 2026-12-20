<?php

namespace Tests\Feature\Update;

use App\Enums\AuditAction;
use App\Enums\UpdateStatus;
use App\Livewire\Settings\Backups;
use App\Models\AuditLog;
use App\Models\SystemUpdate;
use App\Models\User;
use App\Notifications\NewVersionAvailable;
use App\Services\Backup\BackupFile;
use App\Services\Backup\BackupKind;
use App\Services\Backup\Restore\AdminDatabase;
use App\Services\Backup\Restore\DumpInfo;
use App\Services\Backup\Restore\DumpInspector;
use App\Services\Backup\Restore\StoredDatabase;
use App\Services\Backup\RunBackup;
use App\Services\Update\ApplyUpdate;
use App\Services\Update\CloseUpdate;
use App\Services\Update\OpenUpdate;
use App\Services\Update\UpdateGate;
use App\Services\Update\UpdateOverview;
use App\Settings\UpdateSettings;
use App\Support\AuditLogText;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

use function array_column;
use function in_array;
use function str_contains;

class SystemUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_so_uma_atualizacao_aberta_por_vez(): void
    {
        $first = OpenUpdate::start(null, '0.1.0', '0.2.0');

        $this->assertNotNull($first);
        $this->assertSame(UpdateStatus::Conferindo, $first->status);
        $this->assertNull(OpenUpdate::start(null, '0.1.0', '0.2.0'));
        $this->assertTrue(OpenUpdate::current()?->is($first));

        $first->moveTo(UpdateStatus::Concluida);

        $this->assertNull(OpenUpdate::current());
        $this->assertNotNull(OpenUpdate::start(null, '0.2.0', '0.3.0'));
    }

    public function test_fechar_o_que_outro_processo_ja_fechou_nao_audita_de_novo(): void
    {
        $stale = OpenUpdate::start(null, '0.1.0', '0.2.0');
        $this->assertNotNull($stale);
        // Outro processo (o watcher) fecha a mesma atualização antes de este chegar: a cópia em memória ainda está aberta.
        $other = SystemUpdate::query()->findOrFail($stale->id);

        $this->assertTrue((new CloseUpdate)($other, UpdateStatus::Concluida, 'Pronto', AuditAction::UpdateSucceeded));
        $this->assertFalse((new CloseUpdate)($stale, UpdateStatus::Falhou, 'Falhou depois', AuditAction::UpdateFailed));

        $this->assertSame([AuditAction::UpdateSucceeded->value], AuditLog::query()->pluck('action')->map(fn ($a) => $a instanceof AuditAction ? $a->value : $a)->all());
        $this->assertSame([UpdateStatus::Concluida, 'Pronto'], [$stale->status, $stale->message]);
    }

    public function test_a_auditoria_leva_quem_pediu_ou_ninguem_quando_foi_o_sistema(): void
    {
        $admin = User::factory()->admin()->create();
        $byAdmin = OpenUpdate::start($admin, '0.1.0', '0.2.0') ?? throw new RuntimeException('trava');
        (new CloseUpdate)($byAdmin, UpdateStatus::Concluida, 'Pronto', AuditAction::UpdateSucceeded);
        $bySystem = OpenUpdate::start(null, '0.2.0', '0.3.0') ?? throw new RuntimeException('trava');
        (new CloseUpdate)($bySystem, UpdateStatus::Falhou, 'Falhou', AuditAction::UpdateFailed);

        $this->assertSame($admin->id, AuditLog::query()->where('subject', '0.2.0')->firstOrFail()->actor_user_id);
        $this->assertNull(AuditLog::query()->where('subject', '0.3.0')->firstOrFail()->actor_user_id);
    }

    /** @return array<string, array{string}> */
    public static function versoesDoAviso(): array
    {
        return ['sem o v' => ['0.2.0'], 'com o v' => ['v0.2.0']];
    }

    #[DataProvider('versoesDoAviso')]
    public function test_concluir_marca_como_lido_so_o_aviso_aberto_da_versao_que_subiu(string $to): void
    {
        $admin = User::factory()->admin()->create();
        $notice = fn (string $version, string $type = NewVersionAvailable::class) => $admin->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => $type,
            'data' => ['kind' => 'update', 'level' => 'info', 'state' => 'available', 'version' => $version],
        ]);
        $same = $notice('0.2.0');
        $other = $notice('0.3.0');
        $otherType = $notice('0.2.0', 'App\\Notifications\\OutroAviso');
        $update = OpenUpdate::start(null, '0.1.0', $to) ?? throw new RuntimeException('trava');

        app(ApplyUpdate::class)->succeed($update);

        $this->assertNotNull($same->fresh()?->read_at);
        $this->assertNull($other->fresh()?->read_at);
        $this->assertNull($otherType->fresh()?->read_at);
    }

    public function test_mover_grava_o_passo_e_as_fechadas_gravam_o_fim(): void
    {
        $update = OpenUpdate::start(null, '0.1.0', '0.2.0');
        $this->assertNotNull($update);

        $update->moveTo(UpdateStatus::Backup);
        $update->refresh();
        $this->assertNotNull($update->step_at);
        $this->assertNull($update->finished_at);

        $update->moveTo(UpdateStatus::Falhou, 'Deu ruim.');
        $update->refresh();
        $this->assertNotNull($update->finished_at);
        $this->assertSame('Deu ruim.', $update->message);
    }

    public function test_mover_so_vale_se_o_estado_ainda_e_o_esperado(): void
    {
        $update = OpenUpdate::start(null, '0.1.0', '0.2.0') ?? throw new RuntimeException('trava');
        SystemUpdate::query()->whereKey($update->id)->update(['status' => UpdateStatus::Falhou->value]);

        $this->assertFalse($update->moveTo(UpdateStatus::Backup));
        $this->assertSame(UpdateStatus::Falhou, $update->refresh()->status);
    }

    public function test_estados_abertos_e_rotulos(): void
    {
        $this->assertSame([UpdateStatus::Conferindo, UpdateStatus::Backup, UpdateStatus::Aplicando, UpdateStatus::Reiniciando], UpdateStatus::openCases());

        foreach (UpdateStatus::cases() as $status) {
            $this->assertNotSame('', $status->label());
        }
    }

    public function test_compose_guardado_nao_fica_em_texto_puro_no_banco(): void
    {
        $update = OpenUpdate::start(null, '0.1.0', '0.2.0');
        $this->assertNotNull($update);
        $update->update(['previous_compose' => 'services: segredo-do-compose']);

        $raw = DB::table('system_updates')->where('id', $update->id)->value('previous_compose');

        $this->assertIsString($raw);
        $this->assertStringNotContainsString('segredo-do-compose', $raw);
        $this->assertSame('services: segredo-do-compose', $update->fresh()?->previous_compose);
    }

    public function test_backup_manual_e_restauracao_sao_recusados_com_atualizacao_aberta(): void
    {
        Queue::fake();
        Storage::fake('backups');
        Storage::fake('local');
        Storage::disk('backups')->put('dimetal-2026-11-12-0215-diario.dump', 'conteudo');
        $this->mock(DumpInspector::class)->shouldReceive('inspect')->andReturnUsing(
            fn (string $path, string $name) => new DumpInfo($name, CarbonImmutable::now(), 'fluxie', '18.6', '18.5', 'zstd', 269, 1_500_000),
        );
        $this->mock(AdminDatabase::class)->shouldReceive('stored')->andReturn([new StoredDatabase('fluxie_antes_202611131000', CarbonImmutable::now(), 1_000_000)]);
        OpenUpdate::start(null, '0.1.0', '0.2.0');
        $admin = User::factory()->admin()->create();
        $message = 'Há uma atualização do sistema em andamento; espere ela terminar.';

        $page = Livewire::actingAs($admin)->test(Backups::class);
        $page->call('runNow')->assertSet('problem', $message);
        Queue::assertNothingPushed();

        $page->call('chooseStored', 'fluxie_antes_202611131000')->set('confirm', 'RESTAURAR')->call('switchBack')->assertSet('problem', $message);
        Queue::assertNothingPushed();

        $page->call('chooseBackup', 'dimetal-2026-11-12-0215-diario.dump')->set('confirm', 'RESTAURAR')->call('restore')->assertSet('problem', $message);
        Queue::assertNothingPushed();
    }

    /** @return array<string, array{UpdateStatus, bool}> */
    public static function statusesVsDaily(): array
    {
        $skips = [UpdateStatus::Aplicando, UpdateStatus::Reiniciando];

        return collect(UpdateStatus::cases())->mapWithKeys(fn (UpdateStatus $s) => [$s->value => [$s, in_array($s, $skips, true)]])->all();
    }

    #[DataProvider('statusesVsDaily')]
    public function test_diario_so_pula_em_aplicando_e_reiniciando(UpdateStatus $status, bool $skips): void
    {
        $file = new BackupFile('dimetal-2026-11-12-0215-diario.dump', BackupKind::Diario, CarbonImmutable::now(), 1_000_000);
        $run = $this->mock(RunBackup::class);
        $skips ? $run->shouldNotReceive('__invoke') : $run->shouldReceive('__invoke')->once()->andReturn($file);
        OpenUpdate::start(null, '0.1.0', '0.2.0')?->moveTo($status);
        Log::spy();

        $skips
            ? $this->artisan('app:backup-database')->expectsOutputToContain('atualização')->assertSuccessful()
            : $this->artisan('app:backup-database')->expectsOutputToContain('Backup gravado')->assertSuccessful();

        // O console do `schedule:work` ninguém lê: o diário pulado também vai para o log.
        $skips
            ? Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'backup diário foi pulado'))->once()
            : Log::shouldNotHaveReceived('warning');
    }

    public function test_a_tela_mostra_a_atualizacao_aberta_mesmo_com_uma_fechada_mais_nova(): void
    {
        $open = OpenUpdate::start(null, '0.1.0', '0.2.0') ?? throw new RuntimeException('trava');
        $closed = SystemUpdate::query()->create(['status' => UpdateStatus::Falhou, 'from_version' => '0.1.0', 'to_version' => '0.1.5', 'started_at' => now(), 'step_at' => now(), 'finished_at' => now()]);
        $this->assertGreaterThan($open->id, $closed->id);

        $view = app(UpdateOverview::class)->forView('UTC');

        $this->assertSame($open->id, $view['last']->id);
        $this->assertTrue($view['open']);
    }

    /** @return array<string, array{?UpdateStatus, list<string>}> */
    public static function passosPorEstado(): array
    {
        return [
            'sem atualização' => [null, ['pending', 'pending', 'pending', 'pending']],
            'conferindo' => [UpdateStatus::Conferindo, ['running', 'pending', 'pending', 'pending']],
            'backup' => [UpdateStatus::Backup, ['done', 'running', 'pending', 'pending']],
            'aplicando' => [UpdateStatus::Aplicando, ['done', 'done', 'running', 'pending']],
            'reiniciando' => [UpdateStatus::Reiniciando, ['done', 'done', 'done', 'running']],
            'concluída' => [UpdateStatus::Concluida, ['pending', 'pending', 'pending', 'pending']],
            'falhou' => [UpdateStatus::Falhou, ['pending', 'pending', 'pending', 'pending']],
            'revertida' => [UpdateStatus::Revertida, ['pending', 'pending', 'pending', 'pending']],
        ];
    }

    /** @param  list<string>  $states */
    #[DataProvider('passosPorEstado')]
    public function test_cada_passo_da_tela_esta_pendente_em_andamento_ou_feito(?UpdateStatus $status, array $states): void
    {
        if ($status !== null) {
            SystemUpdate::query()->create(['status' => $status, 'from_version' => '0.1.0', 'to_version' => '0.2.0', 'started_at' => now(), 'step_at' => now()]);
        }

        $steps = app(UpdateOverview::class)->forView('UTC')['steps'];

        $this->assertSame(['Conferindo', 'Fazendo backup', 'Aplicando', 'Reiniciando'], array_column($steps, 'label'));
        $this->assertSame($states, array_column($steps, 'state'));
    }

    /** @return array<string, array{string, string}> */
    public static function versoesEmDesenvolvimento(): array
    {
        return [
            'mais de sete letras' => ['sha-0123456789abcdef', '0123456'],
            'exatamente sete' => ['sha-abcdef0', 'abcdef0'],
            'menos de sete' => ['sha-abc', 'abc'],
            'sem o prefixo' => ['edge-build-2', 'edge-bu'],
        ];
    }

    #[DataProvider('versoesEmDesenvolvimento')]
    public function test_a_tela_mostra_os_sete_primeiros_caracteres_da_build(string $build, string $sha): void
    {
        config(['fluxie.version' => null, 'fluxie.build' => $build]);

        $this->assertSame($sha, app(UpdateOverview::class)->forView('UTC')['sha']);
    }

    /** @return array<string, array{Closure(): void, ?string}> */
    public static function motivosParaNaoAtualizar(): array
    {
        return [
            'sem uuid do Coolify' => [fn () => config(['fluxie.resource_uuid' => null]), 'Esta instalação não é um Service do Coolify; atualize pelo painel.'],
            'uuid vazio' => [fn () => config(['fluxie.resource_uuid' => '']), 'Esta instalação não é um Service do Coolify; atualize pelo painel.'],
            'versão de desenvolvimento' => [fn () => config(['fluxie.version' => null, 'fluxie.build' => 'sha-abcdef0']), 'Não há versão nova para instalar.'],
            'sem versão maior' => [fn () => config(['fluxie.version' => '0.2.0']), 'Não há versão nova para instalar.'],
            'sem token' => [fn () => UpdateSettings::setToken(null), 'Salve o token da API do Coolify antes de atualizar.'],
            'tudo certo' => [fn () => null, null],
        ];
    }

    /** @param  Closure(): void  $arrange */
    #[DataProvider('motivosParaNaoAtualizar')]
    public function test_o_que_barra_a_atualizacao_e_a_frase_de_cada_motivo(Closure $arrange, ?string $blocker): void
    {
        config(['fluxie.resource_uuid' => 'svc123', 'fluxie.version' => '0.1.0']);
        UpdateSettings::setToken('7|segredo-do-token');
        UpdateSettings::setLatest(['tag' => 'v0.2.0', 'published_at' => '', 'notes_url' => '', 'compose_url' => 'https://x.example/docker-compose.yml']);
        $arrange();

        $this->assertSame($blocker, app(UpdateGate::class)->blocker());
    }

    public function test_frases_da_auditoria(): void
    {
        $text = fn (AuditAction $a, array $detail = []): string => AuditLogText::sentence(new AuditLog(['action' => $a->value, 'actor_label' => 'Ana', 'subject' => '0.2.0', 'detail' => $detail]));

        $this->assertSame('Ana pediu a atualização para 0.2.0', $text(AuditAction::UpdateRequested));
        $this->assertSame('Atualização para 0.2.0 concluída, pedida por Ana.', $text(AuditAction::UpdateSucceeded));
        $this->assertSame('Atualização para 0.2.0 desfeita, pedida por Ana. Voltou.', $text(AuditAction::UpdateReverted, ['message' => 'Voltou.']));
        $this->assertSame('Atualização para 0.2.0 falhou, pedida por Ana. Erro.', $text(AuditAction::UpdateFailed, ['message' => 'Erro.']));
        $this->assertSame('Configurações', AuditAction::UpdateFailed->group());
    }
}
