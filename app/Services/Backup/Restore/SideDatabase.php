<?php

namespace App\Services\Backup\Restore;

use App\Services\Backup\ConnectionSettings;
use Illuminate\Database\Connection;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

use function array_column;
use function array_map;
use function basename;
use function glob;
use function in_array;
use function intdiv;
use function sprintf;
use function str_replace;
use function trim;

/**
 * O banco novo ao lado do ativo: recebe o `pg_restore` e é conferido antes de qualquer troca. Nada aqui toca o banco em uso;
 * quem chama apaga o banco novo se algo falhar.
 */
class SideDatabase
{
    private const ERROR_LIMIT = 500;

    private const REQUIRED_TABLES = ['users', 'tickets', 'messages', 'settings', 'migrations'];

    public function __construct(private readonly AdminDatabase $admin) {}

    /** @throws RestoreRejected */
    public function restore(string $database, string $dumpPath): void
    {
        AdminDatabase::assertName($database);
        $settings = ConnectionSettings::of(DB::connection());
        $timeout = config()->integer('backup.restore.staging_timeout');

        try {
            $result = Process::env(['PGPASSWORD' => $settings['password'], 'PGSSLMODE' => $settings['sslmode'] ?: 'prefer'])
                ->timeout($timeout)
                ->run([
                    'pg_restore', '--no-owner', '--exit-on-error',
                    '-h', $settings['host'], '-p', $settings['port'], '-U', $settings['username'],
                    '-d', $database, $dumpPath,
                ]);
        } catch (ProcessTimedOutException) {
            throw new RestoreRejected(sprintf('O pg_restore passou de %d minutos e foi interrompido.', intdiv($timeout, 60)));
        }

        if ($result->failed()) {
            $error = str_replace($settings['password'], '***', trim($result->errorOutput())); // senha vazia não troca nada

            // O stderr do pg_restore pode trazer linhas das tabelas (CONTEXT: COPY ...) e a página de andamento é pública: o detalhe
            // fica só no log, a mensagem mostrada leva o código.
            Log::warning('pg_restore falhou na restauração do banco', ['exit' => (int) $result->exitCode(), 'stderr' => Str::limit($error, self::ERROR_LIMIT)]);

            throw new RestoreRejected(sprintf('O pg_restore falhou (código %d). O detalhe está no log do app.', $result->exitCode()));
        }
    }

    /**
     * O banco restaurado tem o esquema esperado, ao menos um admin ativo (senão ninguém entraria) e só migrações que este código
     * conhece (backup de versão mais nova não roda aqui). Migração que falta é normal: o `migrate` roda depois da troca.
     *
     * @throws RestoreRejected
     */
    public function verify(string $database, ?string $version = null): void
    {
        AdminDatabase::assertName($database);

        try {
            $this->check($database, $version);
        } finally {
            // Sessão aberta no banco novo impediria a troca por renomeação.
            $this->admin->forget('pgsql_side');
        }
    }

    /**
     * A TOC de um dump só mostra rótulos; o catálogo do banco restaurado mostra o que de fato foi criado. Função, gatilho, regra, visão,
     * evento, linguagem ou extensão que o sistema não usa nunca ficam em um banco que vai assumir o lugar do ativo (o app roda como o
     * dono do banco e executaria esses objetos). Não cobre expressões de DEFAULT/CHECK nem o que o `pg_restore` executa durante a
     * restauração: por isso o envio de arquivo é só para origem confiável (ver o spec e o roteiro).
     *
     * @throws RestoreRejected
     */
    private function assertOnlyOurObjects(Connection $db): void
    {
        $found = $this->admin->query($db, <<<'SQL'
            select 1 as found where (
                (select count(*) from pg_proc p join pg_namespace n on n.oid = p.pronamespace
                  where n.nspname not in ('pg_catalog', 'information_schema')
                    and not exists (select 1 from pg_depend d where d.objid = p.oid and d.deptype = 'e'))
              + (select count(*) from pg_trigger where not tgisinternal)
              + (select count(*) from pg_rewrite r join pg_class c on c.oid = r.ev_class where c.relnamespace = 'public'::regnamespace and c.relkind = 'r')
              + (select count(*) from pg_class c where c.relnamespace = 'public'::regnamespace and c.relkind in ('v', 'm', 'f'))
              + (select count(*) from pg_event_trigger)
              + (select count(*) from pg_language where lanispl and lanname <> 'plpgsql')
              + (select count(*) from pg_extension where extname not in ('plpgsql', 'pg_trgm'))
            ) > 0
            SQL);

        if ($found !== []) {
            throw new RestoreRejected('O banco restaurado contém objetos que este sistema não usa (funções, gatilhos, visões ou extensões).');
        }
    }

    /** @throws RestoreRejected */
    private function check(string $database, ?string $version): void
    {
        $db = $this->admin->connectionTo($database, 'pgsql_side');

        $tables = array_column($this->admin->query($db, "select table_name from information_schema.tables where table_schema = 'public'"), 'table_name');
        $missing = collect(self::REQUIRED_TABLES)->reject(fn (string $table): bool => in_array($table, $tables, true));

        if ($missing->isNotEmpty()) {
            throw new RestoreRejected('O banco restaurado não tem as tabelas esperadas: '.$missing->implode(', ').'.');
        }

        $this->assertOnlyOurObjects($db);

        if ($this->admin->query($db, "select 1 as found from users where role = 'admin' and active = true limit 1") === []) {
            throw new RestoreRejected('O backup não tem nenhum administrador ativo: depois de restaurar ninguém conseguiria entrar.');
        }

        $this->assertKnownMigrations($db, $version);
    }

    /** @throws RestoreRejected */
    private function assertKnownMigrations(Connection $db, ?string $version): void
    {
        $known = array_map(fn (string $file): string => basename($file, '.php'), glob(database_path('migrations/*.php')) ?: []);
        $stored = array_column($this->admin->query($db, 'select migration from migrations order by migration'), 'migration');
        $unknown = collect($stored)->diff($known);

        if ($unknown->isNotEmpty() && $version !== null) {
            throw new RestoreRejected("Este backup foi feito numa versão mais nova ($version). Atualize o sistema para essa versão antes de restaurar.");
        }

        if ($unknown->isNotEmpty()) {
            throw new RestoreRejected('O backup é de uma versão mais nova do sistema (migrações desconhecidas: '.$unknown->take(3)->implode(', ').').');
        }
    }
}
