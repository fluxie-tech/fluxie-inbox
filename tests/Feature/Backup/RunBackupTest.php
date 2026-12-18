<?php

namespace Tests\Feature\Backup;

use App\Models\User;
use App\Notifications\BackupFailed;
use App\Services\Backup\BackupCatalog;
use App\Services\Backup\BackupKind;
use App\Services\Backup\DumpFailed;
use App\Services\Backup\RunBackup;
use App\Settings\BackupStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

use function array_map;
use function array_search;
use function file_put_contents;
use function is_resource;
use function range;
use function str_contains;

class RunBackupTest extends TestCase
{
    use FakesPgDump, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->isolateTemporaryDumps();
        Storage::fake('backups');
        Notification::fake();
        config(['app.display_timezone' => 'America/Sao_Paulo']);
    }

    private function run_(BackupKind $kind = BackupKind::Diario): mixed
    {
        return app(RunBackup::class)($kind);
    }

    /** @return list<string> */
    private function names(): array
    {
        return array_map(fn ($file) => $file->name, (new BackupCatalog)->all());
    }

    public function test_diario_grava_com_o_nome_certo_e_registra_sucesso(): void
    {
        $this->travelTo('2026-11-11 05:15:00'); // quarta-feira
        $this->fakePgDump();
        BackupStatus::recordFailure('erro antigo');

        $file = $this->run_();

        $this->assertSame('fluxie-2026-11-11-0215-diario.dump', $file?->name);
        $this->assertSame('dump-bytes', Storage::disk('backups')->get('fluxie-2026-11-11-0215-diario.dump'));
        $this->assertSame(['fluxie-2026-11-11-0215-diario.dump'], $this->names());
        $this->assertNull(BackupStatus::lastError());
        $this->assertNotNull(BackupStatus::lastSuccessAt());
        $this->assertSame([], $this->leftoverDumps());
        Notification::assertNothingSent();
    }

    public function test_domingo_no_fuso_de_exibicao_cria_tambem_o_semanal(): void
    {
        $this->travelTo('2026-11-16 01:30:00'); // segunda em UTC, domingo 22:30 em São Paulo
        $this->fakePgDump();

        $this->run_();

        $this->assertEqualsCanonicalizing(
            ['fluxie-2026-11-15-2230-diario.dump', 'fluxie-2026-11-15-2230-semanal.dump'],
            $this->names(),
        );
        $this->assertSame('dump-bytes', Storage::disk('backups')->get('fluxie-2026-11-15-2230-semanal.dump'));
    }

    public function test_dia_comum_nao_cria_semanal(): void
    {
        $this->travelTo('2026-11-12 05:15:00'); // quinta-feira
        $this->fakePgDump();

        $this->run_();

        $this->assertSame(['fluxie-2026-11-12-0215-diario.dump'], $this->names());
    }

    public function test_manual_grava_com_sufixo_manual_e_nunca_cria_semanal(): void
    {
        $this->travelTo('2026-11-15 15:00:00'); // domingo
        $this->fakePgDump();

        $file = $this->run_(BackupKind::Manual);

        $this->assertSame('fluxie-2026-11-15-1200-manual.dump', $file?->name);
        $this->assertSame(['fluxie-2026-11-15-1200-manual.dump'], $this->names());
    }

    public function test_poda_depois_do_sucesso(): void
    {
        $this->travelTo('2026-11-12 05:15:00');
        $this->fakePgDump();
        $catalog = new BackupCatalog;

        foreach (range(1, 7) as $daysAgo) {
            Storage::disk('backups')->put($catalog->name(BackupKind::Diario, CarbonImmutable::now()->subDays($daysAgo)), 'x');
        }

        $this->run_();

        $this->assertCount(7, $this->names());
        $this->assertContains('fluxie-2026-11-12-0215-diario.dump', $this->names());
        $this->assertNotContains('fluxie-2026-11-05-0215-diario.dump', $this->names());
    }

    public function test_falha_nao_poda_nao_apaga_backup_bom_e_avisa_so_os_admins(): void
    {
        $this->travelTo('2026-11-12 05:15:00');
        $this->fakePgDump(dumpExit: 1, dumpStderr: 'pg_dump: erro: conexão recusada');
        $catalog = new BackupCatalog;
        $admin = User::factory()->admin()->create();
        $supervisor = User::factory()->supervisor()->create();

        foreach (range(1, 8) as $daysAgo) {
            Storage::disk('backups')->put($catalog->name(BackupKind::Diario, CarbonImmutable::now()->subDays($daysAgo)), 'x');
        }

        try {
            $this->run_();
            $this->fail('devia lançar DumpFailed');
        } catch (DumpFailed) {
            // esperado
        }

        $this->assertCount(8, $this->names());
        $this->assertStringContainsString('conexão recusada', (string) BackupStatus::lastError());
        $this->assertNull(BackupStatus::lastSuccessAt());
        Notification::assertSentTo($admin, BackupFailed::class);
        Notification::assertNotSentTo($supervisor, BackupFailed::class);
        $this->assertSame([], $this->leftoverDumps());
    }

    public function test_falha_ao_registrar_a_falha_nao_esconde_o_erro_do_dump(): void
    {
        // Banco fora do ar: o estado e o aviso também não gravam, mas quem chama precisa ver o motivo do dump.
        $this->fakePgDump(dumpExit: 1, dumpStderr: 'pg_dump: erro: conexão recusada');
        Notification::shouldReceive('send')->andThrow(new RuntimeException('banco fora do ar'));
        Exceptions::fake();

        try {
            $this->run_();
            $this->fail('devia lançar DumpFailed');
        } catch (DumpFailed $e) {
            $this->assertStringContainsString('conexão recusada', $e->getMessage());
        }

        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'banco fora do ar');
    }

    /** A tela mostra só "não foi possível gravar"; a causa (bucket cheio, 5xx) tem de chegar ao log. */
    public function test_erro_ao_gravar_no_bucket_deixa_a_causa_no_log(): void
    {
        $this->travelTo('2026-11-12 05:15:00');
        $this->fakePgDump();
        $partial = Mockery::mock(Storage::disk('backups'))->makePartial();
        $cause = new RuntimeException('bucket cheio');
        $stream = null;
        $partial->shouldReceive('writeStream')->andReturnUsing(function (string $name, mixed $given) use (&$stream, $cause): never {
            $stream = $given;

            throw $cause;
        });
        Storage::set('backups', $partial);
        Exceptions::fake();

        try {
            $this->run_();
            $this->fail('o backup devia falhar');
        } catch (DumpFailed $e) {
            $this->assertSame('Falha ao gravar o backup no bucket (RuntimeException).', $e->getMessage());
            $this->assertSame(0, $e->getCode());
            $this->assertSame($cause, $e->getPrevious());
        }

        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'bucket cheio');
        $this->assertFalse(is_resource($stream), 'o dump aberto para o envio devia ser fechado');
    }

    public function test_bucket_que_recusa_o_arquivo_registra_a_falha_e_nao_deixa_dump_local(): void
    {
        $this->fakePgDump();
        $partial = Mockery::mock(Storage::disk('backups'))->makePartial();
        $stream = null;
        $partial->shouldReceive('writeStream')->andReturnUsing(function (string $name, mixed $given) use (&$stream): bool {
            $stream = $given;

            return false;
        });
        Storage::set('backups', $partial);
        Exceptions::fake();

        try {
            $this->run_();
            $this->fail('o backup devia falhar');
        } catch (DumpFailed $e) {
            $this->assertSame('Não foi possível gravar o backup no bucket.', $e->getMessage());
        }

        $this->assertSame('Não foi possível gravar o backup no bucket.', BackupStatus::lastError());
        $this->assertFalse(is_resource($stream), 'o dump aberto para o envio devia ser fechado');
        Exceptions::assertNotReported(DumpFailed::class);
        $this->assertSame([], $this->names());
        $this->assertSame([], $this->leftoverDumps());
    }

    public function test_copia_semanal_que_falha_nao_derruba_o_diario(): void
    {
        $this->travelTo('2026-11-16 01:30:00'); // domingo em São Paulo
        $this->fakePgDump();
        $partial = Mockery::mock(Storage::disk('backups'))->makePartial();
        $partial->shouldReceive('copy')->andReturn(false);
        Storage::set('backups', $partial);
        Exceptions::fake();

        $file = $this->run_();

        Exceptions::assertReported(fn (DumpFailed $e): bool => str_contains($e->getMessage(), 'semanal'));

        $this->assertSame('fluxie-2026-11-15-2230-diario.dump', $file?->name);
        $this->assertSame(['fluxie-2026-11-15-2230-diario.dump'], $this->names());
        $this->assertNull(BackupStatus::lastError());
        $this->assertNotNull(BackupStatus::lastSuccessAt());
        Notification::assertNothingSent();
    }

    public function test_listagem_que_falha_depois_do_envio_nao_vira_falha_do_backup(): void
    {
        $this->travelTo('2026-11-12 05:15:00');
        $this->fakePgDump();
        $partial = Mockery::mock(Storage::disk('backups'))->makePartial();
        $partial->shouldReceive('getDriver')->andThrow(new RuntimeException('listagem recusada'));
        Storage::set('backups', $partial);
        Exceptions::fake();

        $file = $this->run_();

        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'listagem recusada');

        $this->assertSame('fluxie-2026-11-12-0215-diario.dump', $file?->name);
        $this->assertSame(10, $file?->size);
        $this->assertNull(BackupStatus::lastError());
        $this->assertNotNull(BackupStatus::lastSuccessAt());
        Notification::assertNothingSent();
    }

    public function test_segunda_execucao_com_o_lock_ocupado_nao_faz_nada(): void
    {
        $this->fakePgDump();
        $lock = Cache::lock('backup-database', 60);
        $this->assertTrue($lock->get());

        $this->assertNull($this->run_());

        $this->assertSame([], $this->names());
        Process::assertNothingRan();
        $lock->release();
    }

    public function test_o_lock_dura_30_minutos_se_o_processo_morrer_no_meio(): void
    {
        // O prazo da trava no Redis corre em tempo real e ignora o travelTo: o cache em memória segue o relógio do teste.
        config(['cache.default' => 'array']);
        $this->travelTo('2026-11-12 05:15:00');
        $held = [];
        Process::fake(function (PendingProcess $process) use (&$held) {
            $command = (array) $process->command;

            if ($command[0] === 'pg_dump') {
                file_put_contents($command[array_search('-f', $command, true) + 1], 'dump-bytes');
                $this->travelTo(CarbonImmutable::now()->addSeconds(1799));
                $held[1799] = ! Cache::lock('backup-database', 60)->get();
                $this->travelTo(CarbonImmutable::now()->addSecond());
                $free = Cache::lock('backup-database', 60);
                $held[1800] = ! $free->get();
                $free->release();
            }

            return Process::result('', '', 0);
        });

        $this->run_();

        $this->assertSame([1799 => true, 1800 => false], $held);
    }

    public function test_o_lock_e_liberado_ao_terminar(): void
    {
        $this->fakePgDump();

        $this->run_();

        $lock = Cache::lock('backup-database', 60);
        $this->assertTrue($lock->get());
        $lock->release();
    }
}
