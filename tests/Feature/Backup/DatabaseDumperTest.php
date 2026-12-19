<?php

namespace Tests\Feature\Backup;

use App\Services\Backup\DatabaseDumper;
use App\Services\Backup\DumpFailed;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeout;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\TestCase;

use function array_search;
use function array_slice;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function in_array;
use function is_dir;
use function mkdir;
use function preg_quote;
use function str_contains;
use function time;
use function touch;
use function unlink;

class DatabaseDumperTest extends TestCase
{
    use FakesPgDump;

    private const PASSWORD = 'S3nh@Secreta';

    protected function setUp(): void
    {
        parent::setUp();

        $this->isolateTemporaryDumps();
        config([
            'database.connections.pgsql.host' => 'pg-beta',
            'database.connections.pgsql.port' => '5432',
            'database.connections.pgsql.database' => 'fluxie',
            'database.connections.pgsql.username' => 'fluxie_user',
            'database.connections.pgsql.password' => self::PASSWORD,
        ]);
        DB::purge('pgsql');
    }

    public function test_monta_o_comando_sem_a_senha(): void
    {
        $this->fakePgDump();

        $path = (new DatabaseDumper)->dump();

        $this->assertSame('dump-bytes', file_get_contents($path));
        $this->assertMatchesRegularExpression('#^'.preg_quote(config()->string('backup.tmp_path'), '#').'/backup-[0-9a-z]{26}\.dump$#', $path);
        Process::assertRan(function (PendingProcess $process) use ($path): bool {
            $command = (array) $process->command;

            return $command[0] === 'pg_dump'
                && array_slice($command, 1, 2) === ['-Fc', '--compress=zstd:3']
                && in_array('pg-beta', $command, true)
                && in_array('fluxie_user', $command, true)
                && in_array('fluxie', $command, true)
                && in_array($path, $command, true)
                && ! str_contains(implode(' ', $command), self::PASSWORD)
                && ($process->environment['PGPASSWORD'] ?? null) === self::PASSWORD
                && $process->timeout === 600;
        });
        Process::assertRan(fn (PendingProcess $process): bool => ((array) $process->command)[0] === 'pg_restore' && in_array('--list', (array) $process->command, true) && $process->timeout === 120);

        unlink($path);
    }

    #[DataProvider('sslModes')]
    public function test_ssl_do_banco_vai_no_ambiente_do_pg_dump_e_o_padrao_e_prefer(string $configured, string $expected): void
    {
        config(['database.connections.pgsql.sslmode' => $configured]);
        DB::purge('pgsql');
        $this->fakePgDump();

        $path = (new DatabaseDumper)->dump();

        Process::assertRan(fn (PendingProcess $process): bool => ((array) $process->command)[0] === 'pg_dump' && ($process->environment['PGSSLMODE'] ?? null) === $expected);

        unlink($path);
    }

    /** @return array<string, array{string, string}> */
    public static function sslModes(): array
    {
        return ['configurado' => ['require', 'require'], 'sem configurar' => ['', 'prefer']];
    }

    public function test_falha_se_pg_dump_sai_com_erro(): void
    {
        $this->fakePgDump(dumpExit: 1, dumpStderr: "pg_dump: erro: conexão recusada\n");

        try {
            (new DatabaseDumper)->dump();
            $this->fail('devia lançar DumpFailed');
        } catch (DumpFailed $e) {
            $this->assertStringContainsString('pg_dump', $e->getMessage());
            $this->assertStringContainsString('conexão recusada', $e->getMessage());
            $this->assertSame('pg_dump falhou (código 1): pg_dump: erro: conexão recusada', $e->getMessage());
        }

        $this->assertSame([], $this->leftoverDumps());
    }

    public function test_saida_de_erro_so_com_espacos_nao_vira_detalhe_da_mensagem(): void
    {
        $this->fakePgDump(dumpExit: 2, dumpStderr: "\n");

        try {
            (new DatabaseDumper)->dump();
            $this->fail('devia lançar DumpFailed');
        } catch (DumpFailed $e) {
            $this->assertSame('pg_dump falhou (código 2).', $e->getMessage());
        }
    }

    public function test_falha_se_o_arquivo_fica_vazio(): void
    {
        $this->fakePgDump(content: '');

        $this->expectException(DumpFailed::class);

        try {
            (new DatabaseDumper)->dump();
        } finally {
            $this->assertSame([], $this->leftoverDumps());
        }
    }

    public function test_falha_se_pg_restore_list_falha(): void
    {
        $this->fakePgDump(listExit: 1);

        $this->expectExceptionMessage('O dump gerado não passou na conferência do pg_restore (código 1): pg_restore: erro');

        try {
            (new DatabaseDumper)->dump();
        } finally {
            $this->assertSame([], $this->leftoverDumps());
        }
    }

    public function test_timeout_do_pg_dump_vira_dump_failed_e_apaga_o_parcial(): void
    {
        Process::fake(function (PendingProcess $process) {
            $command = (array) $process->command;
            file_put_contents($command[array_search('-f', $command, true) + 1], 'parcial');

            throw new ProcessTimedOutException(new SymfonyTimeout(new SymfonyProcess($command), SymfonyTimeout::TYPE_GENERAL), new FakeProcessResult);
        });

        try {
            (new DatabaseDumper)->dump();
            $this->fail('devia lançar DumpFailed');
        } catch (DumpFailed $e) {
            $this->assertStringContainsString('passou de', $e->getMessage());
            $this->assertSame('pg_dump passou de 10 minutos e foi interrompido.', $e->getMessage());
            $this->assertStringNotContainsString('pg_dump -Fc', $e->getMessage());
        }

        $this->assertSame([], $this->leftoverDumps());
    }

    public function test_timeout_da_conferencia_do_pg_restore_diz_os_minutos_e_apaga_o_dump(): void
    {
        Process::fake(function (PendingProcess $process) {
            $command = (array) $process->command;

            if ($command[0] === 'pg_dump') {
                file_put_contents($command[array_search('-f', $command, true) + 1], 'dump-bytes');

                return Process::result('', '', 0);
            }

            throw new ProcessTimedOutException(new SymfonyTimeout(new SymfonyProcess($command), SymfonyTimeout::TYPE_GENERAL), new FakeProcessResult);
        });

        try {
            (new DatabaseDumper)->dump();
            $this->fail('devia lançar DumpFailed');
        } catch (DumpFailed $e) {
            $this->assertSame('A conferência do pg_restore passou de 2 minutos e foi interrompido.', $e->getMessage());
        }

        $this->assertSame([], $this->leftoverDumps());
    }

    public function test_apaga_dumps_temporarios_orfaos_com_mais_de_um_dia(): void
    {
        $this->fakePgDump();
        $this->travelTo(now()); // congela o relógio: o limite de 24 h é um instante exato
        $directory = config()->string('backup.tmp_path');
        is_dir($directory) || mkdir($directory, 0777, true);
        $old = $directory.'/backup-orfao-velho.dump';
        $fresh = $directory.'/backup-orfao-novo.dump';
        $onTheLimit = $directory.'/backup-orfao-no-limite.dump';
        file_put_contents($old, 'x');
        file_put_contents($fresh, 'x');
        file_put_contents($onTheLimit, 'x');
        touch($old, time() - 2 * 86400);
        touch($onTheLimit, now()->subHours(24)->getTimestamp());

        $path = (new DatabaseDumper)->dump();

        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($fresh);
        $this->assertFileExists($onTheLimit);

        unlink($onTheLimit);
        unlink($fresh);
        unlink($path);
    }

    public function test_mensagem_de_erro_nao_tem_a_senha(): void
    {
        $this->fakePgDump(dumpExit: 1, dumpStderr: 'FATAL: autenticação falhou para a senha '.self::PASSWORD);

        try {
            (new DatabaseDumper)->dump();
            $this->fail('devia lançar DumpFailed');
        } catch (DumpFailed $e) {
            $this->assertStringNotContainsString(self::PASSWORD, $e->getMessage());
            $this->assertStringNotContainsString('pg_dump -Fc', $e->getMessage());
        }
    }
}
