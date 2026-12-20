<?php

namespace Tests\Feature\Backup\Restore;

use App\Enums\ChannelStatus;
use App\Enums\UpdateStatus;
use App\Enums\UserRole;
use App\Jobs\RecoverMessagesJob;
use App\Jobs\RestoreDatabaseJob;
use App\Models\AuditLog;
use App\Models\Channel;
use App\Models\SystemUpdate;
use App\Models\User;
use App\Notifications\BackupRestored;
use App\Notifications\UpdateFinished;
use App\Services\Backup\BackupFile;
use App\Services\Backup\BackupKind;
use App\Services\Backup\DumpFailed;
use App\Services\Backup\Restore\AdminDatabase;
use App\Services\Backup\Restore\DumpInfo;
use App\Services\Backup\Restore\DumpInspector;
use App\Services\Backup\Restore\InvalidDump;
use App\Services\Backup\Restore\Maintenance;
use App\Services\Backup\Restore\RestoreDatabase;
use App\Services\Backup\Restore\RestoreProgress;
use App\Services\Backup\Restore\RestoreRejected;
use App\Services\Backup\Restore\RestoreRequest;
use App\Services\Backup\Restore\RestoreSource;
use App\Services\Backup\Restore\SideDatabase;
use App\Services\Backup\Restore\StoredDatabase;
use App\Services\Backup\Restore\SwapFailed;
use App\Services\Backup\RunBackup;
use App\Services\Update\OpenUpdate;
use App\Settings\BackupStatus;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

use function array_column;
use function array_filter;
use function array_keys;
use function array_values;
use function count;
use function json_encode;
use function str_repeat;
use function str_starts_with;

/** O orquestrador com os colaboradores trocados por mocks que anotam a ordem das chamadas. */
class RestoreDatabaseTest extends TestCase
{
    use RefreshDatabase;

    private const NOW = '2026-11-12 18:00:00';

    private const STAGING = 'fluxie_restaurando_202611121500';

    private const ARCHIVE = 'fluxie_antes_202611121500';

    /** @var list<string> */
    private array $calls = [];

    private MockInterface $sources;

    private MockInterface $inspector;

    private MockInterface $backup;

    private MockInterface $admin;

    private MockInterface $side;

    private MockInterface $maintenance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::NOW);
        config(['app.display_timezone' => 'America/Sao_Paulo']);
        Queue::fake();
        Notification::fake();

        $note = function (string $call, mixed $return = null): Closure {
            return function () use ($call, $return) {
                $this->calls[] = $call;

                return $return;
            };
        };

        $this->sources = $this->mock(RestoreSource::class);
        $this->sources->shouldReceive('fetch')->andReturnUsing(function () {
            $this->calls[] = 'fetch';

            return ['path' => '/tmp/restore-x.dump', 'name' => 'dimetal-2026-11-12-1000-manual.dump'];
        })->byDefault();
        $this->sources->shouldReceive('discard')->andReturnUsing($note('discard'))->byDefault();

        $this->inspector = $this->mock(DumpInspector::class);
        $this->inspector->shouldReceive('inspect')->andReturnUsing(function (string $path, string $name) {
            $this->calls[] = 'inspect';

            return new DumpInfo($name, CarbonImmutable::parse('2026-11-12 16:00:00', 'UTC'), 'fluxie', '18.6', '18.6', 'zstd', 269, 1000);
        })->byDefault();

        $this->backup = $this->mock(RunBackup::class);
        $this->backup->shouldReceive('__invoke')->andReturnUsing(function (BackupKind $kind) {
            $this->calls[] = 'backup:'.$kind->value;

            return new BackupFile('dimetal-2026-11-12-1500-antes.dump', $kind, CarbonImmutable::now(), 10);
        })->byDefault();

        $this->admin = $this->mock(AdminDatabase::class);
        $this->admin->shouldReceive('active')->andReturn('fluxie')->byDefault();
        $this->admin->shouldReceive('exists')->andReturn(false)->byDefault();
        $this->admin->shouldReceive('create')->andReturnUsing(fn (string $name) => $this->calls[] = 'create:'.$name)->byDefault();
        $this->admin->shouldReceive('drop')->andReturnUsing(fn (string $name) => $this->calls[] = 'drop:'.$name)->byDefault();
        $this->admin->shouldReceive('swap')->andReturnUsing(fn (string $active, string $incoming, string $archive) => $this->calls[] = "swap:$active,$incoming,$archive")->byDefault();
        $this->admin->shouldReceive('stored')->andReturn([])->byDefault();

        $this->side = $this->mock(SideDatabase::class);
        $this->side->shouldReceive('restore')->andReturnUsing(fn (string $db) => $this->calls[] = 'restore:'.$db)->byDefault();
        $this->side->shouldReceive('verify')->andReturnUsing(fn (string $db) => $this->calls[] = 'verify:'.$db)->byDefault();

        $this->maintenance = $this->mock(Maintenance::class);
        $this->maintenance->shouldReceive('problem')->andReturn(null)->byDefault();
        $this->maintenance->shouldReceive('enter')->andReturnUsing($note('enter'))->byDefault();
        $this->maintenance->shouldReceive('leave')->andReturnUsing($note('leave'))->byDefault();
        $this->maintenance->shouldReceive('migrate')->andReturnUsing($note('migrate'))->byDefault();
        $this->maintenance->shouldReceive('restartWorkers')->andReturnUsing($note('restart'))->byDefault();

        User::factory()->admin()->create();
    }

    private function request(string $mode = 'restore', string $source = 'bucket:dimetal-2026-11-12-1000-manual.dump'): RestoreRequest
    {
        return new RestoreRequest($mode, $source, 'Jessé <jotasx@example.com>');
    }

    private function run_(?RestoreRequest $request = null): void
    {
        app(RestoreDatabase::class)($request ?? $this->request());
    }

    private function state(): array
    {
        return app(RestoreProgress::class)->get();
    }

    public function test_verify_recebe_a_versao_do_nome_do_backup(): void
    {
        $this->sources->shouldReceive('fetch')->andReturn(['path' => '/tmp/restore-x.dump', 'name' => 'fluxie-2026-11-12-1000-manual-v0.3.0.dump']);
        $this->side->shouldReceive('verify')->once()->with(self::STAGING, '0.3.0');

        $this->run_($this->request(source: 'bucket:fluxie-2026-11-12-1000-manual-v0.3.0.dump'));

        $this->assertSame('done', $this->state()['status']);
    }

    public function test_restaura_na_ordem_do_spec(): void
    {
        Log::spy();

        $this->run_();

        $this->assertSame([
            'fetch', 'inspect', 'backup:antes', 'create:'.self::STAGING, 'restore:'.self::STAGING, 'verify:'.self::STAGING,
            'enter', 'swap:fluxie,'.self::STAGING.','.self::ARCHIVE, 'migrate', 'restart', 'leave', 'discard',
        ], $this->calls);
        $state = $this->state();
        $this->assertSame('done', $state['status']);
        $this->assertSame(['done', 'done', 'done', 'done', 'done', 'done', 'done', 'done'], array_column($state['steps'], 'state'));
        $this->assertSame(['inspect', 'safety', 'restore', 'verify', 'swap', 'migrate', 'resume', 'recover'], array_column($state['steps'], 'key'));
        $this->assertSame('dimetal-2026-11-12-1000-manual.dump', BackupStatus::lastRestore()['file'] ?? null);
        $this->assertSame('Jessé <jotasx@example.com>', BackupStatus::lastRestore()['actor'] ?? null);
    }

    /** O backup feito pelo botão de atualizar leva a linha aberta: depois da troca ela não pode travar backups nem gerar alerta falso. */
    public function test_atualizacao_aberta_que_veio_no_banco_restaurado_e_fechada_sem_alerta(): void
    {
        $this->maintenance->shouldReceive('migrate')->andReturnUsing(function (): void {
            $this->calls[] = 'migrate';
            // o banco restaurado chega com a atualização que estava em `backup` quando o dump foi feito
            OpenUpdate::start(null, '0.1.0', '0.2.0')?->moveTo(UpdateStatus::Backup);
        });

        $this->run_();

        $this->assertSame('done', $this->state()['status']);
        $this->assertNull(OpenUpdate::current());
        $update = SystemUpdate::query()->sole();
        $this->assertSame(UpdateStatus::Falhou, $update->status);
        $this->assertSame('Fechada pela restauração do banco.', $update->message);
        $this->assertNotNull($update->notified_at);
        $this->assertNotNull($update->finished_at);

        $this->artisan('app:update-watch')->assertSuccessful();
        Notification::assertNotSentTo(User::all(), UpdateFinished::class);
        $this->assertSame(['restore.succeeded'], AuditLog::query()->pluck('action')->all());
    }

    public function test_sucesso_grava_restore_succeeded_na_auditoria(): void
    {
        $this->run_();

        $log = AuditLog::query()->sole();
        $this->assertSame('restore.succeeded', $log->action);
        $this->assertSame('dimetal-2026-11-12-1000-manual.dump', $log->subject);
        $this->assertSame('Jessé <jotasx@example.com>', $log->actor_label);
        $this->assertSame('restore', $log->detail['mode'] ?? null);
        $this->assertStringContainsString('Restauração concluída', (string) ($log->detail['message'] ?? ''));
    }

    public function test_voltar_ao_banco_guardado_grava_o_modo_switch(): void
    {
        $stored = new StoredDatabase('fluxie_antes_202611110900', CarbonImmutable::parse('2026-11-11 09:00:00', 'America/Sao_Paulo'), 1000);
        $this->admin->shouldReceive('stored')->andReturn([$stored]);

        $this->run_($this->request('switch', 'fluxie_antes_202611110900'));

        $log = AuditLog::query()->sole();
        $this->assertSame('restore.succeeded', $log->action);
        $this->assertSame('switch', $log->detail['mode'] ?? null);
    }

    public function test_falha_grava_restore_failed_sem_a_saida_bruta_do_erro(): void
    {
        $this->maintenance->shouldReceive('migrate')->andThrow(new RuntimeException('falha com a senha S3nh@Secreta'));
        $this->admin->shouldReceive('exists')->with(self::STAGING)->andReturn(true);

        $this->run_();

        $log = AuditLog::query()->sole();
        $this->assertSame('restore.failed', $log->action);
        $this->assertSame('Jessé <jotasx@example.com>', $log->actor_label);
        $this->assertStringNotContainsString('S3nh@Secreta', (string) json_encode(AuditLog::query()->get()->toArray()));
    }

    public function test_recusa_antes_de_ler_o_arquivo_tambem_grava_a_falha_com_a_origem(): void
    {
        $this->inspector->shouldReceive('inspect')->andThrow(new InvalidDump('Este arquivo não é um backup deste sistema.'));

        $this->run_();

        $log = AuditLog::query()->sole();
        $this->assertSame('restore.failed', $log->action);
        $this->assertSame('bucket:dimetal-2026-11-12-1000-manual.dump', $log->subject);
    }

    public function test_arquivo_recusado_nao_cria_banco_nem_entra_em_manutencao(): void
    {
        $this->inspector->shouldReceive('inspect')->andThrow(new InvalidDump('Este arquivo não é um backup deste sistema.'));

        $this->run_();

        $this->assertSame(['fetch', 'discard'], $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertSame('Este arquivo não é um backup deste sistema.', $this->state()['message']);
    }

    public function test_falha_no_backup_de_seguranca_aborta(): void
    {
        $this->backup->shouldReceive('__invoke')->andThrow(new DumpFailed('pg_dump falhou (código 1).'));

        $this->run_();

        $this->assertNotContains('create:'.self::STAGING, $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertSame('safety', collect($this->state()['steps'])->firstWhere('state', 'failed')['key']);
    }

    public function test_backup_em_andamento_aborta_com_mensagem_clara(): void
    {
        $this->backup->shouldReceive('__invoke')->andReturn(null);

        $this->run_();

        $this->assertNotContains('create:'.self::STAGING, $this->calls);
        $this->assertStringContainsString('backup em andamento', $this->state()['message']);
    }

    public function test_falha_na_restauracao_apaga_o_banco_novo(): void
    {
        $this->side->shouldReceive('restore')->andThrow(new RestoreRejected('O pg_restore falhou (código 1).'));
        $this->admin->shouldReceive('exists')->with(self::STAGING)->andReturn(true);

        $this->run_();

        $this->assertContains('drop:'.self::STAGING, $this->calls);
        $this->assertNotContains('enter', $this->calls);
        $this->assertSame('failed', $this->state()['status']);
    }

    public function test_falha_na_verificacao_apaga_o_banco_novo_e_nao_troca(): void
    {
        $this->side->shouldReceive('verify')->andThrow(new RestoreRejected('O backup não tem nenhum administrador ativo.'));
        $this->admin->shouldReceive('exists')->with(self::STAGING)->andReturn(true);

        $this->run_();

        $this->assertContains('drop:'.self::STAGING, $this->calls);
        $this->assertNotContains('enter', $this->calls);
        $this->assertSame([], array_filter($this->calls, fn (string $call): bool => str_starts_with($call, 'swap:')));
        $this->assertStringContainsString('administrador', $this->state()['message']);
    }

    public function test_falha_na_troca_sai_da_manutencao_e_mantem_o_banco_antigo(): void
    {
        $this->admin->shouldReceive('swap')->andThrow(new SwapFailed('Não foi possível trocar o banco; o banco anterior continua ativo.'));
        $this->admin->shouldReceive('exists')->with(self::STAGING)->andReturn(true);

        $this->run_();

        $this->assertContains('enter', $this->calls);
        $this->assertContains('leave', $this->calls);
        $this->assertNotContains('migrate', $this->calls);
        $this->assertContains('drop:'.self::STAGING, $this->calls);
        $this->assertSame('failed', $this->state()['status']);
    }

    public function test_falha_na_migracao_desfaz_a_troca(): void
    {
        $this->maintenance->shouldReceive('migrate')->andThrow(new RestoreRejected('As migrações do esquema falharam.'));
        $this->admin->shouldReceive('exists')->with(self::STAGING)->andReturn(true);

        $this->run_();

        $swaps = array_values(array_filter($this->calls, fn (string $call): bool => str_starts_with($call, 'swap:')));
        $this->assertSame(['swap:fluxie,'.self::STAGING.','.self::ARCHIVE, 'swap:fluxie,'.self::ARCHIVE.','.self::STAGING], $swaps);
        $this->assertContains('leave', $this->calls);
        $this->assertContains('drop:'.self::STAGING, $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertNull(BackupStatus::lastRestore());
    }

    public function test_sempre_sai_da_manutencao_mesmo_com_erro_inesperado(): void
    {
        $this->maintenance->shouldReceive('migrate')->andThrow(new RuntimeException('falha com a senha S3nh@Secreta'));
        $this->admin->shouldReceive('exists')->with(self::STAGING)->andReturn(true);

        $this->run_();

        $this->assertContains('leave', $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertStringNotContainsString('S3nh@Secreta', $this->state()['message']);
        $this->assertStringContainsString('RuntimeException', $this->state()['message']);
    }

    public function test_falha_ao_sair_da_manutencao_e_registrada_e_o_lock_e_liberado(): void
    {
        Exceptions::fake();
        $this->maintenance->shouldReceive('migrate')->andThrow(new RuntimeException('migração quebrou'));
        $this->maintenance->shouldReceive('leave')->andThrow(new RuntimeException('não saiu da manutenção'));
        $this->admin->shouldReceive('exists')->with(self::STAGING)->andReturn(true);

        $this->run_();

        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'não saiu da manutenção');
        $this->assertSame('failed', $this->state()['status']);
        $lock = Cache::lock('restore-database', 60);
        $this->assertTrue($lock->get(), 'o lock foi liberado');
        $lock->release();
    }

    public function test_segunda_restauracao_com_o_lock_ocupado_e_recusada(): void
    {
        $lock = Cache::lock('restore-database', 60);
        $this->assertTrue($lock->get());

        try {
            $this->run_();
            $this->fail('devia lançar RestoreRejected');
        } catch (RestoreRejected $e) {
            $this->assertStringContainsString('em andamento', $e->getMessage());
        }

        $this->assertSame([], $this->calls);
        $this->assertSame('idle', $this->state()['status']);
        $lock->release();
    }

    public function test_recupera_so_dos_canais_ativos_e_conectados_desde_o_backup_ate_72h(): void
    {
        $ok = Channel::factory()->connected()->create(['waha_session' => 'a']);
        Channel::factory()->create(['waha_session' => 'b', 'status' => ChannelStatus::STOPPED]);
        Channel::factory()->connected()->create(['waha_session' => 'c', 'active' => false]);

        $this->run_();

        Queue::assertPushed(RecoverMessagesJob::class, 1);
        Queue::assertPushed(RecoverMessagesJob::class, fn (RecoverMessagesJob $job): bool => $job->channelId === $ok->id
            && $job->from->equalTo(CarbonImmutable::parse('2026-11-12 16:00:00', 'UTC'))
            && $job->to->equalTo(CarbonImmutable::parse(self::NOW, 'UTC'))
            // Recuperação pós-restauração que não trouxe nada não vira alerta ("0 mensagens em 0 conversas" no sino de todo mundo).
            && ! $job->manual);
    }

    public function test_backup_antigo_recupera_no_maximo_72h(): void
    {
        Channel::factory()->connected()->create(['waha_session' => 'a']);
        $this->inspector->shouldReceive('inspect')->andReturn(new DumpInfo('x.dump', CarbonImmutable::parse('2026-11-01 10:00:00', 'UTC'), 'fluxie', '18.6', '18.6', 'zstd', 1, 1));

        $this->run_();

        Queue::assertPushed(RecoverMessagesJob::class, fn (RecoverMessagesJob $job): bool => $job->from->equalTo(CarbonImmutable::parse(self::NOW, 'UTC')->subHours(72)));
    }

    public function test_switch_nao_restaura_nem_faz_backup_de_seguranca(): void
    {
        $stored = new StoredDatabase('fluxie_antes_202611110900', CarbonImmutable::parse('2026-11-11 09:00:00', 'America/Sao_Paulo'), 1000);
        $this->admin->shouldReceive('stored')->andReturn([$stored]);
        Channel::factory()->connected()->create(['waha_session' => 'a']);

        $this->run_($this->request('switch', 'fluxie_antes_202611110900'));

        $this->assertSame(['enter', 'swap:fluxie,fluxie_antes_202611110900,'.self::ARCHIVE, 'migrate', 'restart', 'leave'], $this->calls);
        $this->assertSame('done', $this->state()['status']);
        $this->assertSame(['swap', 'migrate', 'resume', 'recover'], array_column($this->state()['steps'], 'key'));
        Queue::assertPushed(RecoverMessagesJob::class, fn (RecoverMessagesJob $job): bool => $job->from->equalTo($stored->createdAt));
    }

    public function test_nome_do_banco_guardado_que_ja_existe_avanca_um_minuto(): void
    {
        // Achado na prova real: restaurar duas vezes no mesmo minuto repetia o nome do banco guardado.
        $this->admin->shouldReceive('exists')->with(self::ARCHIVE)->andReturn(true);

        $this->run_();

        $this->assertContains('swap:fluxie,'.self::STAGING.',fluxie_antes_202611121501', $this->calls);
        $this->assertSame('done', $this->state()['status']);
    }

    public function test_voltar_logo_depois_de_restaurar_nao_repete_o_nome_do_proprio_banco_guardado(): void
    {
        // Achado na prova real: o banco guardado tem o nome do minuto da restauração; voltar a ele no mesmo minuto colidia.
        $stored = new StoredDatabase(self::ARCHIVE, CarbonImmutable::parse('2026-11-12 15:00:00', 'America/Sao_Paulo'), 1000);
        $this->admin->shouldReceive('stored')->andReturn([$stored]);

        $this->run_($this->request('switch', self::ARCHIVE));

        $this->assertContains('swap:fluxie,'.self::ARCHIVE.',fluxie_antes_202611121501', $this->calls);
        $this->assertSame('done', $this->state()['status']);
    }

    public function test_switch_com_nome_forjado_e_recusado(): void
    {
        $this->admin->shouldReceive('stored')->andReturn([new StoredDatabase('fluxie_antes_202611110900', CarbonImmutable::now(), 1)]);

        $this->run_($this->request('switch', 'postgres'));

        $this->assertSame([], $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertStringContainsString('não existe mais', $this->state()['message']);
    }

    public function test_ambiente_sem_manutencao_compartilhada_no_worker_aborta_antes_de_tudo(): void
    {
        $this->maintenance->shouldReceive('problem')->andReturn('APP_MAINTENANCE_DRIVER=cache é obrigatório.');

        $this->run_();

        $this->assertSame(['discard'], $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertStringContainsString('APP_MAINTENANCE_DRIVER=cache', $this->state()['message']);
    }

    public function test_voltar_ao_banco_guardado_tambem_exige_o_ambiente_pronto(): void
    {
        $this->maintenance->shouldReceive('problem')->andReturn('O cache está no banco.');
        $this->admin->shouldReceive('stored')->andReturn([new StoredDatabase('fluxie_antes_202611110900', CarbonImmutable::now(), 1)]);

        $this->run_($this->request('switch', 'fluxie_antes_202611110900'));

        $this->assertSame([], $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertSame('O cache está no banco.', $this->state()['message']);
    }

    public function test_o_lock_dura_30_minutos_se_o_processo_morrer_no_meio(): void
    {
        // O prazo da trava no Redis corre em tempo real e ignora o travelTo: o cache em memória segue o relógio do teste.
        config(['cache.default' => 'array', 'backup.restore.cutover_deadline' => 7200]);
        $held = [];
        $this->inspector->shouldReceive('inspect')->andReturnUsing(function (string $path, string $name) use (&$held) {
            $this->travel(1799)->seconds();
            $held[1799] = ! Cache::lock('restore-database', 60)->get();
            $this->travel(1)->second();
            $free = Cache::lock('restore-database', 60);
            $held[1800] = ! $free->get();
            $free->release();

            return new DumpInfo($name, CarbonImmutable::parse('2026-11-12 16:00:00', 'UTC'), 'fluxie', '18.6', '18.6', 'zstd', 269, 1000);
        });

        $this->run_();

        $this->assertSame([1799 => true, 1800 => false], $held);
    }

    public function test_falha_ao_registrar_o_fim_ainda_sai_da_manutencao_e_libera_o_lock(): void
    {
        Exceptions::fake();
        Log::shouldReceive('notice')->andThrow(new RuntimeException('log fora do ar'));

        try {
            $this->run_();
            $this->fail('devia propagar a falha do log');
        } catch (RuntimeException $e) {
            $this->assertSame('log fora do ar', $e->getMessage());
        }

        $this->assertContains('leave', $this->calls);
        $lock = Cache::lock('restore-database', 60);
        $this->assertTrue($lock->get(), 'o lock foi liberado');
        $lock->release();
    }

    public function test_nome_de_banco_que_nao_cabe_nas_regras_aborta_antes_das_etapas_caras(): void
    {
        $this->admin->shouldReceive('active')->andReturn('Fluxie-Prod');

        $this->run_();

        $this->assertNotContains('fetch', $this->calls);
        $this->assertNotContains('backup:antes', $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertStringContainsString('nome do banco', $this->state()['message']);
    }

    public function test_falha_depois_de_voltar_ao_ar_nao_desfaz_a_restauracao(): void
    {
        // Achado da revisão: uma falha no fim (aviso aos admins) chamava o `undo` com o sistema já no ar e gravando no banco novo.
        Notification::shouldReceive('send')->andThrow(new RuntimeException('fila fora do ar'));

        $this->run_();

        $swaps = array_values(array_filter($this->calls, fn (string $call): bool => str_starts_with($call, 'swap:')));
        $this->assertCount(1, $swaps, 'a troca não foi desfeita');
        $this->assertSame(1, count(array_keys($this->calls, 'leave', true)));
        $this->assertSame('done', $this->state()['status']);
        $this->assertStringContainsString('aviso aos administradores', $this->state()['message']);
    }

    public function test_falha_na_recuperacao_de_mensagens_nao_desfaz_a_restauracao(): void
    {
        Channel::factory()->connected()->create(['waha_session' => 'a']);
        Channel::retrieved(function (): void {
            throw new RuntimeException('canal indisponível');
        });

        $this->run_();

        $swaps = array_values(array_filter($this->calls, fn (string $call): bool => str_starts_with($call, 'swap:')));
        $this->assertCount(1, $swaps);
        $this->assertSame('done', $this->state()['status']);
        $this->assertStringContainsString('recuperação das mensagens', $this->state()['message']);
    }

    public function test_falha_do_backup_de_seguranca_mostra_mensagem_publica_sem_o_stderr(): void
    {
        $this->backup->shouldReceive('__invoke')->andThrow(new DumpFailed('pg_dump falhou (código 1): connection to server at "10.0.0.5" failed'));

        $this->run_();

        $this->assertStringNotContainsString('10.0.0.5', $this->state()['message']);
        $this->assertStringContainsString('backup de segurança', $this->state()['message']);
    }

    public function test_passou_do_tempo_seguro_antes_da_troca_aborta_sem_entrar_em_manutencao(): void
    {
        $this->admin->shouldReceive('create')->andReturnUsing(function (string $name) {
            $this->calls[] = 'create:'.$name;
            $this->travel(12)->minutes();
        });
        $this->admin->shouldReceive('exists')->with(self::STAGING)->andReturn(true);

        $this->run_();

        $this->assertNotContains('enter', $this->calls);
        $this->assertContains('drop:'.self::STAGING, $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertStringContainsString('tempo', $this->state()['message']);
    }

    public function test_se_nao_da_para_desfazer_a_troca_o_sistema_fica_em_manutencao(): void
    {
        Exceptions::fake();
        $this->maintenance->shouldReceive('migrate')->andThrow(new RestoreRejected('As migrações do esquema falharam.'));
        $calls = 0;
        $this->admin->shouldReceive('swap')->andReturnUsing(function (string $active, string $incoming, string $archive) use (&$calls) {
            $this->calls[] = "swap:$active,$incoming,$archive";

            if (++$calls === 2) {
                throw new SwapFailed('não foi possível voltar');
            }
        });

        $this->run_();

        $this->assertNotContains('leave', $this->calls, 'preso em manutenção de propósito: o banco pode estar meio migrado');
        $this->assertSame('failed', $this->state()['status']);
        $this->assertSame('As migrações do esquema falharam. Atenção: não foi possível desfazer a troca; o sistema foi deixado em manutenção. Confira o banco ativo e rode `php artisan up` quando estiver certo.', $this->state()['message']);
        $this->assertStringContainsString('manutenção', $this->state()['message']);
        Exceptions::assertReported(fn (SwapFailed $e): bool => $e->getMessage() === 'não foi possível voltar');
    }

    public function test_log_e_aviso_aos_admins_no_fim(): void
    {
        Log::spy();

        $this->run_();

        Log::shouldHaveReceived('notice')->withArgs(fn (string $message, array $context): bool => ($context['result'] ?? null) === 'ok'
            && ($context['actor'] ?? null) === 'Jessé <jotasx@example.com>'
            && ($context['source'] ?? null) === 'bucket:dimetal-2026-11-12-1000-manual.dump')->once();
        Notification::assertSentTo(User::query()->where('role', UserRole::ADMIN->value)->first(), BackupRestored::class);
    }

    public function test_o_job_roda_na_fila_history_e_chama_o_orquestrador(): void
    {
        $request = $this->request();
        $restore = $this->mock(RestoreDatabase::class);
        $restore->shouldReceive('__invoke')->once()->with($request);

        $job = new RestoreDatabaseJob($request);

        $this->assertSame('history', $job->queue);
        $this->assertSame(840, $job->timeout);
        $this->assertSame(1, $job->tries);
        $job->handle($restore);
    }

    public function test_o_job_nao_estoura_quando_a_restauracao_e_recusada_por_lock(): void
    {
        $restore = $this->mock(RestoreDatabase::class);
        $restore->shouldReceive('__invoke')->andThrow(new RestoreRejected('Já há uma restauração em andamento.'));

        Log::spy();

        (new RestoreDatabaseJob($this->request()))->handle($restore);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['erro' => 'Já há uma restauração em andamento.']);
    }

    public function test_o_lock_e_liberado_ao_terminar_com_ou_sem_erro(): void
    {
        $this->inspector->shouldReceive('inspect')->once()->andThrow(new InvalidDump('x'));
        $this->run_();

        $lock = Cache::lock('restore-database', 60);
        $this->assertTrue($lock->get());
        $lock->release();
        Mockery::close();
    }

    public function test_nome_guardado_ocupado_a_vida_toda_para_de_avancar_em_60_minutos(): void
    {
        $this->admin->shouldReceive('exists')->andReturn(true);

        $this->run_();

        $this->assertContains('swap:fluxie,'.self::STAGING.',fluxie_antes_202611121600', $this->calls);
    }

    public function test_nome_ativo_longo_demais_para_o_banco_de_restauracao_e_recusado_antes_de_tudo(): void
    {
        // 40 letras: o banco de restauração passa de 63 caracteres, o guardado ainda cabe.
        $this->admin->shouldReceive('active')->andReturn(str_repeat('a', 40));

        $this->run_();

        $this->assertSame(['discard'], $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertStringContainsString('O nome do banco ativo não permite criar o banco de restauração', $this->state()['message']);
    }

    public function test_voltar_com_nome_ativo_longo_demais_para_o_banco_guardado_e_recusado(): void
    {
        // 45 letras: o nome do banco guardado novo passa de 63 caracteres; o que volta tem nome válido.
        $this->admin->shouldReceive('active')->andReturn(str_repeat('a', 45));
        $this->admin->shouldReceive('stored')->andReturn([new StoredDatabase('fluxie_antes_202611110900', CarbonImmutable::now(), 1)]);

        $this->run_($this->request('switch', 'fluxie_antes_202611110900'));

        $this->assertSame([], $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertStringContainsString('O nome do banco ativo não permite criar o banco de restauração', $this->state()['message']);
    }

    public function test_voltar_a_banco_guardado_com_nome_invalido_e_recusado(): void
    {
        $this->admin->shouldReceive('stored')->andReturn([new StoredDatabase('Fluxie-Antes', CarbonImmutable::now(), 1)]);

        $this->run_($this->request('switch', 'Fluxie-Antes'));

        $this->assertSame([], $this->calls);
        $this->assertSame('failed', $this->state()['status']);
        $this->assertStringContainsString('O nome do banco ativo não permite criar o banco de restauração', $this->state()['message']);
    }
}
