<?php

namespace Tests\Feature\Update;

use App\Enums\AuditAction;
use App\Enums\UpdateStatus;
use App\Events\SystemUpdateChanged;
use App\Jobs\ApplyUpdateJob;
use App\Models\AuditLog;
use App\Models\SystemUpdate;
use App\Models\User;
use App\Notifications\NewVersionAvailable;
use App\Services\Backup\BackupFile;
use App\Services\Backup\BackupKind;
use App\Services\Backup\DumpFailed;
use App\Services\Backup\ManualBackupState;
use App\Services\Backup\Restore\RestoreProgress;
use App\Services\Backup\RunBackup;
use App\Services\Update\ApplyUpdate;
use App\Services\Update\CoolifyException;
use App\Services\Update\OpenUpdate;
use App\Settings\UpdateSettings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ApplyUpdateTest extends TestCase
{
    use FakesUpdateWorld;
    use RefreshDatabase;

    private SystemUpdate $update;

    private bool $backupForbidden = false;

    private bool $backupRan = false;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        $this->prepareUpdateSettings();
        $this->update = OpenUpdate::start(null, '0.1.0', '0.2.0') ?? throw new RuntimeException('trava');
    }

    private function backupFile(): BackupFile
    {
        return new BackupFile('dimetal-2026-11-17-1000-manual.dump', BackupKind::Manual, CarbonImmutable::now(), 5_000_000);
    }

    private function backupOk(): MockInterface
    {
        return $this->mock(RunBackup::class, fn (MockInterface $m) => $m->shouldReceive('__invoke')->once()->with(BackupKind::Manual)->andReturn($this->backupFile()));
    }

    /** O backup não pode rodar neste teste; quem confere é o `apply()`, pelo efeito (a exceção do Mockery seria engolida pelo job). */
    private function noBackup(): void
    {
        $this->backupForbidden = true;
        $this->mock(RunBackup::class, fn (MockInterface $m) => $m->shouldReceive('__invoke')->andReturnUsing(function (): BackupFile {
            $this->backupRan = true;

            return $this->backupFile();
        }));
    }

    private function apply(): SystemUpdate
    {
        $this->fakeWorld();
        app(ApplyUpdate::class)($this->update);

        if ($this->backupForbidden) {
            $this->assertFalse($this->backupRan, 'O backup não podia rodar.');
        }

        return $this->update->refresh();
    }

    /** @return list<Request> */
    private function composeWrites(): array
    {
        return array_values(array_filter($this->writes(), fn (Request $r): bool => $r->method() === 'PATCH' && str_ends_with($r->url(), '/svc123')));
    }

    /** @return list<array<string, mixed>> */
    private function envValues(): array
    {
        return array_map(fn (Request $r): array => $r->data(), array_values(array_filter($this->writes(), fn (Request $r): bool => str_ends_with($r->url(), '/envs'))));
    }

    private function assertNothingChangedBehaviourInCoolify(): void
    {
        $this->assertSame([], $this->composeWrites());
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '/svc123/restart'));
        foreach ($this->envValues() as $env) {
            $this->assertSame('0.1.0', $env['value']); // só a gravação de prova do pré-voo: a versão que já roda
        }
    }

    private function audit(AuditAction $action): AuditLog
    {
        return AuditLog::query()->where('action', $action->value)->firstOrFail();
    }

    public function test_caminho_feliz_guarda_o_anterior_grava_o_novo_e_pede_o_reinicio_com_pull(): void
    {
        $this->backupOk();

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Reiniciando, $update->status);
        $this->assertSame('dimetal-2026-11-17-1000-manual.dump', $update->backup_file);
        $this->assertSame(self::CURRENT_COMPOSE, $update->previous_compose);
        $this->assertSame('0.1.0', $update->previous_version);

        $compose = $this->composeWrites();
        $this->assertCount(1, $compose);
        $this->assertSame(base64_encode($this->releaseCompose()), $compose[0]->data()['docker_compose_raw']);
        $this->assertSame('0.2.0', $this->envs['FLUXIE_VERSION']);
        Http::assertSent(fn (Request $r): bool => $r->method() === 'POST' && $r->url() === self::PANEL.'/svc123/restart?latest=true');
    }

    /** O Coolify já tem o compose da versão anterior; `$edit` muda o que a Release nova traz. O app novo se apresenta quando é trocado. */
    private function installedFromRelease(string $edit = '', string $to = ''): void
    {
        $installed = $this->fixture('release-0.1.0-docker-compose.yml');
        $this->world['service_get'] = [200, ['uuid' => 'svc123', 'docker_compose_raw' => $installed]];
        $this->world['release_compose'] = [200, str_replace($edit, $to, $this->releaseCompose())];
        $this->world['deploy'] = function (Request $r): array {
            str_contains($r->url(), 'uuid-app/') && UpdateSettings::reportRunning('app', '0.2.0');

            return [200, ['message' => 'ok']];
        };
    }

    /** @return list<string> os contêineres trocados e `restart` para o reinício completo, na ordem */
    private function replaced(): array
    {
        $urls = array_map(fn (Request $r): string => $r->url(), array_filter($this->writes(), fn (Request $r): bool => $r->method() === 'POST' && ! str_ends_with($r->url(), '/envs')));

        return array_values(array_map(fn (string $url): string => preg_match('~/applications/uuid-(\w+)/start\?latest=true$~', $url, $m) === 1 ? $m[1] : basename((string) strtok($url, '?')), $urls));
    }

    public function test_so_o_app_mudou_troca_so_os_conteineres_dele_com_o_worker_por_ultimo(): void
    {
        $this->backupOk();
        $this->installedFromRelease();

        $this->assertSame(UpdateStatus::Reiniciando, $this->apply()->status);
        $this->assertSame(['app', 'reverb', 'scheduler', 'worker'], $this->replaced());
    }

    /** @return array<string, array{string, string}> */
    public static function mudancasForaDoApp(): array
    {
        return [
            'imagem do banco' => ['image: postgres:', 'image: postgres-novo:'],
            'imagem do RustFS' => ['image: rustfs/rustfs:', 'image: rustfs/rustfs-novo:'],
            'imagem do WAHA' => ['image: devlikeapro/waha:', 'image: devlikeapro/waha-novo:'],
        ];
    }

    #[DataProvider('mudancasForaDoApp')]
    public function test_release_que_mexe_em_outro_servico_reinicia_tudo(string $edit, string $to): void
    {
        $this->assertStringContainsString($edit, $this->releaseCompose());
        $this->backupOk();
        $this->installedFromRelease($edit, $to);

        $this->assertSame(UpdateStatus::Reiniciando, $this->apply()->status);
        $this->assertSame(['restart'], $this->replaced());
    }

    public function test_compose_do_coolify_que_nao_se_le_reinicia_tudo(): void
    {
        $this->backupOk();
        $this->installedFromRelease();
        $this->world['service_get'] = [200, ['uuid' => 'svc123', 'docker_compose_raw' => "services:\n  app: [aberto"]];

        $this->assertSame(UpdateStatus::Reiniciando, $this->apply()->status);
        $this->assertSame(['restart'], $this->replaced());
    }

    /** @return array<string, array{string, mixed, list<string>}> */
    public static function trocaQueNaoCompleta(): array
    {
        return [
            'Coolify sem a lista de componentes' => ['components', [404, ['message' => 'Not found.']], ['restart']],
            'componente que o Coolify não conhece' => ['components', [200, [['uuid' => 'uuid-app', 'name' => 'app']]], ['restart']],
            'troca recusada' => ['deploy', [400, ['message' => 'não']], ['app', 'restart']],
        ];
    }

    /** @param  list<string>  $expected */
    #[DataProvider('trocaQueNaoCompleta')]
    public function test_troca_parcial_que_falha_termina_no_reinicio_completo(string $key, mixed $stub, array $expected): void
    {
        $this->backupOk();
        $this->installedFromRelease();
        $this->world[$key] = $stub;

        $this->assertSame(UpdateStatus::Reiniciando, $this->apply()->status);
        $this->assertSame($expected, $this->replaced());
    }

    public function test_app_novo_que_nao_sobe_deixa_os_outros_na_versao_anterior_para_o_vigia_decidir(): void
    {
        $this->backupOk();
        $this->installedFromRelease();
        $this->world['deploy'] = [200, ['message' => 'ok']];

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Reiniciando, $update->status);
        $this->assertStringContainsString('vigia', (string) $update->message);
        $this->assertSame(['app'], $this->replaced());
    }

    public function test_avisa_as_telas_e_espera_a_contagem_antes_de_trocar(): void
    {
        Event::fake([SystemUpdateChanged::class]);
        $this->backupOk();
        Sleep::whenFakingSleep(fn () => $this->assertSame([], $this->replaced()));

        $this->apply();

        Event::assertDispatched(fn (SystemUpdateChanged $e): bool => $e->broadcastWith() === ['state' => 'restarting', 'seconds' => 30]);
        Sleep::assertSequence([Sleep::for(30)->seconds()]);
    }

    public function test_o_backup_termina_antes_de_qualquer_troca_no_coolify(): void
    {
        $this->mock(RunBackup::class, fn (MockInterface $m) => $m->shouldReceive('__invoke')->once()->andReturnUsing(function (): BackupFile {
            $this->assertSame([], $this->composeWrites());
            Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '/restart?latest'));

            return $this->backupFile();
        }));

        $this->assertSame(UpdateStatus::Reiniciando, $this->apply()->status);
    }

    /** @return array<string, array{string, array{int, mixed}, string}> */
    public static function falhasDoPrevoo(): array
    {
        return [
            'sem deploy' => ['probe', [403, ['message' => 'Missing required permissions: deploy']], 'deploy'],
            'compose da release não baixa' => ['release_compose', [500, 'erro'], 'docker-compose.yml da Release'],
        ];
    }

    /** @param  array{int, mixed}  $stub */
    #[DataProvider('falhasDoPrevoo')]
    public function test_falha_do_prevoo_para_em_falhou_sem_backup_e_sem_trocar_nada(string $key, array $stub, string $mention): void
    {
        $this->noBackup();
        $this->world[$key] = $stub;

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertStringContainsString($mention, (string) $update->message);
        $this->assertNothingChangedBehaviourInCoolify();
        $this->assertStringContainsString($mention, $this->audit(AuditAction::UpdateFailed)->detail['message']);
        $this->assertSame('0.2.0', $this->audit(AuditAction::UpdateFailed)->subject);
    }

    /** @return array<string, array{Closure, string}> */
    public static function ocupadoDuranteOBackup(): array
    {
        return [
            'restauração' => [fn () => app(RestoreProgress::class)->begin('Restaurando', ['inspect']), 'restauração'],
            'backup manual' => [fn () => app(ManualBackupState::class)->markStarted(), 'backup'],
        ];
    }

    /** A restauração ou o backup manual que começa depois do pré-voo (durante o backup da atualização) ainda barra a troca. */
    #[DataProvider('ocupadoDuranteOBackup')]
    public function test_restauracao_ou_backup_que_comeca_durante_o_backup_falha_sem_trocar_nada(Closure $start, string $contains): void
    {
        $this->mock(RunBackup::class, fn (MockInterface $m) => $m->shouldReceive('__invoke')->once()->andReturnUsing(function () use ($start): BackupFile {
            $start();

            return $this->backupFile();
        }));

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertStringContainsString($contains, (string) $update->message);
        $this->assertNothingChangedBehaviourInCoolify();
    }

    public function test_backup_que_falha_deixa_falhou_e_o_coolify_sem_troca(): void
    {
        $this->mock(RunBackup::class, fn (MockInterface $m) => $m->shouldReceive('__invoke')->once()->andThrow(new DumpFailed('pg_dump saiu com erro.')));

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertStringContainsString('pg_dump saiu com erro.', (string) $update->message);
        $this->assertSame('O backup antes da atualização falhou: pg_dump saiu com erro.', $update->message);
        $this->assertNull($update->backup_file);
        $this->assertNothingChangedBehaviourInCoolify();
        $this->assertNotNull($this->audit(AuditAction::UpdateFailed));
    }

    public function test_backup_ja_em_andamento_deixa_falhou(): void
    {
        $this->mock(RunBackup::class, fn (MockInterface $m) => $m->shouldReceive('__invoke')->once()->andReturnNull());

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertStringContainsString('Já há um backup em andamento', (string) $update->message);
        $this->assertNothingChangedBehaviourInCoolify();
    }

    /** @return array<string, array{string}> */
    public static function leiturasDoCoolifyDepoisDoBackup(): array
    {
        return ['variáveis' => ['envs_get'], 'compose' => ['service_get']];
    }

    /** O pré-voo leu o Coolify, mas ele cai durante o backup: ainda nada foi gravado, então só fecha como `falhou`. */
    #[DataProvider('leiturasDoCoolifyDepoisDoBackup')]
    public function test_coolify_que_cai_depois_do_backup_falha_sem_gravar_nada(string $key): void
    {
        $this->backupOk();
        $reads = 0;
        $this->world[$key] = function (Request $request) use ($key, &$reads) {
            return ++$reads === 1 ? $this->defaultStub($key, $request) : [500, ['message' => 'Internal Server Error']];
        };

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertSame('O Coolify respondeu com erro interno (HTTP 500).', $update->message);
        $this->assertSame('dimetal-2026-11-17-1000-manual.dump', $update->backup_file);
        $this->assertNull($update->previous_compose);
        $this->assertNothingChangedBehaviourInCoolify();
        $this->assertNotNull($this->audit(AuditAction::UpdateFailed));
    }

    public function test_concluir_uma_atualizacao_ja_fechada_nao_audita_de_novo_nem_marca_o_aviso(): void
    {
        $admin = User::factory()->admin()->create();
        $notice = $admin->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => NewVersionAvailable::class,
            'data' => ['kind' => 'update', 'state' => 'available', 'version' => '0.2.0'],
        ]);
        SystemUpdate::query()->whereKey($this->update->id)->update(['status' => UpdateStatus::Falhou->value, 'message' => 'Fechada por outro processo.']);

        app(ApplyUpdate::class)->succeed($this->update);

        $this->assertSame(UpdateStatus::Falhou, $this->update->refresh()->status);
        $this->assertSame('Fechada por outro processo.', $this->update->message);
        $this->assertNull(AuditLog::query()->where('action', AuditAction::UpdateSucceeded->value)->first());
        $this->assertNull($notice->fresh()?->read_at);
    }

    public function test_se_a_atualizacao_foi_fechada_durante_o_backup_nada_e_aplicado(): void
    {
        $this->mock(RunBackup::class, fn (MockInterface $m) => $m->shouldReceive('__invoke')->once()->andReturnUsing(function (): BackupFile {
            SystemUpdate::query()->whereKey($this->update->id)->update(['status' => UpdateStatus::Falhou->value]);

            return $this->backupFile();
        }));

        $this->assertSame(UpdateStatus::Falhou, $this->apply()->status);
        $this->assertNull($this->update->previous_compose); // nem a leitura do Coolify para aplicar chegou a rodar
        $this->assertNothingChangedBehaviourInCoolify();
    }

    public function test_restart_falhando_regrava_compose_e_versao_guardados_e_fica_revertida(): void
    {
        $this->envs['FLUXIE_VERSION'] = '0.1.0';
        $this->backupOk();
        $this->world['restart'] = [422, ['message' => 'boom']];

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Revertida, $update->status);
        $this->assertStringContainsString('HTTP 422', (string) $update->message);
        $compose = $this->composeWrites();
        $this->assertCount(2, $compose);
        $this->assertSame(base64_encode($this->releaseCompose()), $compose[0]->data()['docker_compose_raw']);
        $this->assertSame(base64_encode(self::CURRENT_COMPOSE), $compose[1]->data()['docker_compose_raw']);
        $this->assertSame('0.1.0', $this->envs['FLUXIE_VERSION']);
        $this->assertSame('0.2.0', $this->envValues()[1]['value']);
        $this->assertSame('0.1.0', $this->envValues()[2]['value']);
        $this->assertStringContainsString('HTTP 422', $this->audit(AuditAction::UpdateReverted)->detail['message']);
        $this->assertNull(AuditLog::query()->where('action', AuditAction::UpdateFailed->value)->first());
    }

    /** @return array<string, array{mixed}> */
    public static function restartSemRespostaClara(): array
    {
        return [
            'sem conexão ou timeout' => [fn () => throw new ConnectionException('cURL error 28: Operation timed out')],
            'HTTP 500' => [[500, ['message' => 'Internal Server Error']]],
        ];
    }

    /** Sem resposta clara o reinício pode ter acontecido: fica em `reiniciando` e o vigia decide pela versão que sobe. */
    #[DataProvider('restartSemRespostaClara')]
    public function test_restart_sem_resposta_clara_fica_reiniciando_sem_regravar(mixed $stub): void
    {
        $this->envs['FLUXIE_VERSION'] = '0.1.0';
        $this->backupOk();
        $this->world['restart'] = $stub;

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Reiniciando, $update->status);
        $this->assertStringContainsString('vigia', (string) $update->message);
        $this->assertCount(1, $this->composeWrites());
        $this->assertSame('0.2.0', $this->envs['FLUXIE_VERSION']);
        $this->assertNull(AuditLog::query()->whereIn('action', [AuditAction::UpdateReverted->value, AuditAction::UpdateFailed->value])->first());
    }

    public function test_instalacao_sem_a_variavel_ganha_a_versao_rodando_no_prevoo_e_a_volta_a_regrava(): void
    {
        $this->assertArrayNotHasKey('FLUXIE_VERSION', $this->envs);
        $this->backupOk();
        $this->world['restart'] = [422, ['message' => 'boom']];

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Revertida, $update->status);
        $this->assertSame('0.1.0', $update->previous_version);
        $values = array_column($this->envValues(), 'value');
        $this->assertSame(['0.1.0', '0.1.0', '0.2.0', '0.1.0'], $values); // PATCH 404, POST do pré-voo, versão nova, devolução
        $this->assertNotContains('', $values);
        $this->assertSame('0.1.0', $this->envs['FLUXIE_VERSION']);
    }

    public function test_erro_inesperado_depois_da_primeira_escrita_tambem_devolve_e_e_relancado(): void
    {
        $this->envs['FLUXIE_VERSION'] = '0.1.0';
        $this->backupOk();
        $this->world['envs_patch'] = function (Request $r) {
            $r['value'] === '0.2.0' && throw new RuntimeException('falha que não é do Coolify');

            return Http::response(['uuid' => 'e'], 200);
        };
        $this->fakeWorld();

        try {
            app(ApplyUpdate::class)($this->update);
            $this->fail('Esperava a exceção inesperada relançada.');
        } catch (RuntimeException $e) {
            $this->assertSame('falha que não é do Coolify', $e->getMessage());
        }

        $this->assertSame(UpdateStatus::Revertida, $this->update->refresh()->status);
        $compose = $this->composeWrites();
        $this->assertSame(base64_encode(self::CURRENT_COMPOSE), end($compose)->data()['docker_compose_raw']);
        $this->assertSame('0.1.0', $this->envs['FLUXIE_VERSION']);
        $this->assertNotNull($this->audit(AuditAction::UpdateReverted));
    }

    public function test_o_token_nunca_aparece_no_estado_na_auditoria_nem_no_log(): void
    {
        $token = 'tok-secreto-123';
        UpdateSettings::setToken($token);
        Log::spy();
        $this->envs['FLUXIE_VERSION'] = '0.1.0';
        $this->backupOk();
        $this->world['restart'] = [422, ['message' => "erro com {$token}"]];

        $this->assertSame(UpdateStatus::Revertida, $this->apply()->status);

        // Mesmo com o painel ecoando o token no corpo do erro, nada que o app grava ou registra o leva.
        $failed = OpenUpdate::start(null, '0.2.0', '0.3.0') ?? throw new RuntimeException('trava');
        (new ApplyUpdateJob($failed->id))->failed(new RuntimeException('erro de rede'));
        $stored = json_encode([SystemUpdate::query()->get()->toArray(), AuditLog::query()->get()->toArray()], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($token, (string) $stored);
        Log::shouldNotHaveReceived('error', fn (string $message, array $context = []): bool => str_contains($message.json_encode($context), $token));
        Http::assertSent(fn (Request $r): bool => $r->hasHeader('Authorization', 'Bearer '.$token)); // o token foi usado de fato
    }

    public function test_se_a_devolucao_tambem_falha_fica_falhou_com_o_caminho_da_recuperacao(): void
    {
        $this->envs['FLUXIE_VERSION'] = '0.1.0';
        $this->backupOk();
        $this->world['restart'] = [422, ['message' => 'boom']];
        $patches = 0;
        $this->world['service_patch'] = function () use (&$patches) {
            return ++$patches === 1 ? Http::response(['message' => 'ok'], 200) : Http::response(['message' => 'x'], 502);
        };

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertStringContainsString('docs/deploy.md', (string) $update->message);
        $this->assertStringContainsString('(O Coolify respondeu com erro interno (HTTP 502).)', (string) $update->message);
        $this->assertNotNull($this->audit(AuditAction::UpdateFailed));
    }

    /** @return array<string, array{string, string}> */
    public static function variaveisDeVersaoNoCoolify(): array
    {
        return [
            'vazia' => ['', '0.1.0'],
            'prendendo outra versão' => ['0.0.9', '0.0.9'],
        ];
    }

    /** O que a devolução regrava é a variável que o Coolify tinha; só sem valor útil entra a versão que roda. */
    #[DataProvider('variaveisDeVersaoNoCoolify')]
    public function test_a_versao_guardada_para_devolver_e_a_variavel_do_coolify_ou_a_que_roda(string $value, string $expected): void
    {
        // O pré-voo grava a variável; a leitura de antes de aplicar é a segunda e é a que vale: aqui o Coolify devolve o que o caso pede.
        $reads = 0;
        $this->world['envs_get'] = function (Request $request) use (&$reads, $value) {
            return ++$reads === 1 ? $this->defaultStub('envs_get', $request) : [200, [['key' => 'FLUXIE_VERSION', 'value' => $value, 'is_preview' => false]]];
        };
        $this->backupOk();
        $this->world['restart'] = [422, ['message' => 'boom']];

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Revertida, $update->status);
        $this->assertSame($expected, $update->previous_version);
        $this->assertSame($expected, $this->envs['FLUXIE_VERSION']);
        $this->assertSame(2, $reads);
    }

    public function test_devolver_com_erro_que_nao_e_do_coolify_diz_so_erro_inesperado(): void
    {
        $this->update->update(['previous_compose' => 'services: {}', 'previous_version' => '0.1.0']);
        $this->world['service_patch'] = fn () => throw new RuntimeException('detalhe interno');
        $this->fakeWorld();

        app(ApplyUpdate::class)->revert($this->update, 'o sistema não subiu.');

        $update = $this->update->refresh();
        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertSame('o sistema não subiu. Não foi possível devolver o compose e a versão anteriores (erro inesperado). Siga a recuperação do docs/deploy.md.', $update->message);
    }

    /** @return array<string, array{UpdateStatus}> */
    public static function estadosAlemDeConferindo(): array
    {
        return [
            'backup' => [UpdateStatus::Backup],
            'concluida' => [UpdateStatus::Concluida],
        ];
    }

    /** Simula o vigia fechando a atualização no meio do job: o Http do passo muda a linha no banco antes de responder. */
    private function closedByWatcherDuring(string $stub, UpdateStatus $to, mixed $response): void
    {
        $this->world[$stub] = function () use ($to, $response): mixed {
            // só depois do backup: o pré-voo também lê as variáveis
            SystemUpdate::query()->whereKey($this->update->id)->where('status', '<>', UpdateStatus::Conferindo->value)->update(['status' => $to->value]);

            return $response;
        };
    }

    public function test_vigia_fecha_entre_a_conferencia_e_o_backup_o_job_nao_faz_backup_nem_reabre(): void
    {
        $this->noBackup();
        $this->world['manifest'] = function (): array {
            SystemUpdate::query()->whereKey($this->update->id)->update(['status' => UpdateStatus::Falhou->value]);

            return [200, $this->fixture('ghcr-manifest-0.1.0.json')];
        };

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertSame([], $this->composeWrites());
    }

    public function test_vigia_fecha_antes_de_aplicar_o_job_nao_grava_nem_reinicia(): void
    {
        $this->backupOk();
        $this->closedByWatcherDuring('envs_get', UpdateStatus::Falhou, [200, [['key' => 'FLUXIE_VERSION', 'value' => '0.1.0', 'is_preview' => false]]]);

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertSame([], $this->composeWrites());
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '/svc123/restart'));
    }

    public function test_vigia_devolve_durante_a_gravacao_o_job_nao_reabre_nem_reinicia(): void
    {
        $this->backupOk();
        $this->closedByWatcherDuring('service_patch', UpdateStatus::Revertida, [200, ['message' => 'ok']]);

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Revertida, $update->status);
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '/svc123/restart'));
        // o que o job gravou depois da devolução do vigia é desfeito: o último compose e a última versão são os anteriores
        $composes = $this->composeWrites();
        $this->assertSame(self::CURRENT_COMPOSE, base64_decode((string) end($composes)->data()['docker_compose_raw']));
        $envs = $this->envValues();
        $this->assertSame('0.1.0', end($envs)['value']);
    }

    public function test_desfazer_a_gravacao_que_falha_deixa_falhou_com_a_recuperacao_e_pede_novo_alerta(): void
    {
        Exceptions::fake();
        $this->backupOk();
        $patches = 0;
        $this->world['service_patch'] = function () use (&$patches): array {
            if (++$patches === 1) { // o vigia devolve enquanto o job grava, e já avisou
                SystemUpdate::query()->whereKey($this->update->id)->update(['status' => UpdateStatus::Revertida->value, 'notified_at' => now()]);

                return [200, ['message' => 'ok']];
            }

            return [500, ['message' => 'quebrou']];
        };

        $update = $this->apply();

        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertNull($update->notified_at);
        Exceptions::assertReported(fn (CoolifyException $e): bool => $e->status === 500);
        $this->assertStringContainsString('docs/deploy.md', (string) $update->message);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::UpdateFailed->value)->count());
    }

    #[DataProvider('estadosAlemDeConferindo')]
    public function test_job_repetido_em_estado_posterior_nao_chama_nada(UpdateStatus $status): void
    {
        $this->noBackup();
        $this->update->moveTo($status);

        $this->apply();

        Http::assertNothingSent();
        $this->assertSame($status, $this->update->status);
    }

    public function test_job_usa_a_fila_history_uma_tentativa_e_timeout_de_900(): void
    {
        $job = new ApplyUpdateJob($this->update->id);

        $this->assertSame('history', $job->queue);
        $this->assertSame(1, $job->tries);
        $this->assertSame(900, $job->timeout);
    }

    public function test_job_executa_a_atualizacao(): void
    {
        $this->backupOk();
        $this->fakeWorld();

        (new ApplyUpdateJob($this->update->id))->handle(app(ApplyUpdate::class));

        $this->assertSame(UpdateStatus::Reiniciando, $this->update->refresh()->status);
    }

    /** @return array<string, array{UpdateStatus, UpdateStatus}> */
    public static function falhaDoJob(): array
    {
        return [
            'conferindo' => [UpdateStatus::Conferindo, UpdateStatus::Falhou],
            'backup' => [UpdateStatus::Backup, UpdateStatus::Falhou],
            'aplicando fica para o vigia' => [UpdateStatus::Aplicando, UpdateStatus::Aplicando],
            'reiniciando fica para o vigia' => [UpdateStatus::Reiniciando, UpdateStatus::Reiniciando],
        ];
    }

    #[DataProvider('falhaDoJob')]
    public function test_failed_do_job_so_fecha_o_que_ainda_nao_mexeu_no_coolify(UpdateStatus $from, UpdateStatus $expected): void
    {
        $this->update->moveTo($from);

        (new ApplyUpdateJob($this->update->id))->failed(new RuntimeException('segredo-que-nao-pode-vazar'));

        $this->update->refresh();
        $this->assertSame($expected, $this->update->status);
        $this->assertStringNotContainsString('segredo-que-nao-pode-vazar', (string) $this->update->message);
    }
}
