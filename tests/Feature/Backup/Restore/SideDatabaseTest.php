<?php

namespace Tests\Feature\Backup\Restore;

use App\Services\Backup\Restore\AdminDatabase;
use App\Services\Backup\Restore\RestoreRejected;
use App\Services\Backup\Restore\SideDatabase;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Process\ProcessResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeout;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\Concerns\UsesOwnActiveDatabase;
use Tests\TestCase;

class SideDatabaseTest extends TestCase
{
    use UsesOwnActiveDatabase;

    private const PASSWORD = 'S3nh@Secreta';

    private AdminDatabase $admin;

    private SideDatabase $side;

    private string $database;

    private mixed $realPassword;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useOwnActiveDatabase();
        $this->realPassword = config('database.connections.pgsql.password');
        $this->admin = new AdminDatabase;
        $this->side = new SideDatabase($this->admin);
        // O banco ativo é só desta thread (useOwnActiveDatabase); a data no futuro evita esbarrar em outro teste da mesma thread.
        $this->database = AdminDatabase::stagingName($this->admin->active(), CarbonImmutable::now()->addYears(5));
    }

    protected function tearDown(): void
    {
        // Os testes de comando trocam a senha da configuração; a limpeza precisa da verdadeira.
        config(['database.connections.pgsql.password' => $this->realPassword]);
        DB::purge('pgsql');
        $this->admin = new AdminDatabase;

        if (isset($this->database) && $this->admin->exists($this->database)) {
            DB::connection('pgsql_admin')->statement('DROP DATABASE "'.$this->database.'" WITH (FORCE)');
        }

        parent::tearDown();
    }

    /** Um banco novo com o esquema mínimo que a verificação exige. */
    private function schema(bool $admin = true, ?string $migration = null, bool $withTickets = true): void
    {
        $this->admin->create($this->database);
        $db = $this->admin->connectionTo($this->database, 'pgsql_side');
        $db->statement('create table users (id serial primary key, role text not null, active boolean not null)');
        $db->statement('create table messages (id serial primary key)');
        $db->statement('create table settings (id serial primary key)');
        $db->statement('create table migrations (id serial primary key, migration text not null, batch int not null)');

        if ($withTickets) {
            $db->statement('create table tickets (id serial primary key)');
        }

        if ($admin) {
            $db->insert("insert into users (role, active) values ('admin', true), ('atendente', true)");
        } else {
            $db->insert("insert into users (role, active) values ('admin', false), ('supervisor', true)");
        }

        $known = basename((string) (glob(database_path('migrations/*.php'))[0] ?? 'x.php'), '.php');
        $db->insert('insert into migrations (migration, batch) values (?, 1)', [$migration ?? $known]);
    }

    private function useSecretPassword(): void
    {
        config(['database.connections.pgsql.password' => self::PASSWORD]);
        DB::purge('pgsql');
        $this->admin = new AdminDatabase;
        $this->side = new SideDatabase($this->admin);
    }

    public function test_restore_monta_o_comando_sem_a_senha(): void
    {
        $this->useSecretPassword();
        Process::fake(fn (PendingProcess $process) => Process::result('', '', 0));

        $this->side->restore($this->database, '/tmp/arquivo.dump');

        Process::assertRan(function (PendingProcess $process): bool {
            $command = (array) $process->command;

            return $command[0] === 'pg_restore'
                && in_array('--no-owner', $command, true)
                && in_array('--exit-on-error', $command, true)
                && in_array($this->database, $command, true)
                && end($command) === '/tmp/arquivo.dump'
                && ! str_contains(implode(' ', $command), self::PASSWORD)
                && ($process->environment['PGPASSWORD'] ?? null) === self::PASSWORD
                && $process->timeout === 600;
        });
    }

    public function test_restore_com_erro_vira_rejected_sem_a_senha(): void
    {
        $this->useSecretPassword();
        Process::fake(fn (PendingProcess $process) => Process::result('', 'pg_restore: error: could not execute query para a senha '.self::PASSWORD, 1));

        try {
            $this->side->restore($this->database, '/tmp/arquivo.dump');
            $this->fail('devia lançar RestoreRejected');
        } catch (RestoreRejected $e) {
            $this->assertStringContainsString('pg_restore falhou', $e->getMessage());
            $this->assertStringNotContainsString(self::PASSWORD, $e->getMessage());
        }
    }

    public function test_mensagem_publica_do_erro_nao_leva_o_stderr_que_pode_ter_dado_de_cliente(): void
    {
        Log::spy();
        $stderr = 'pg_restore: error: COPY failed for table "users": ERROR: x CONTEXT: COPY users, line 1: "joao@cliente.com 5511999990000"';
        Process::fake(fn (PendingProcess $process) => Process::result('', $stderr, 1));

        try {
            $this->side->restore($this->database, '/tmp/arquivo.dump');
            $this->fail('devia lançar RestoreRejected');
        } catch (RestoreRejected $e) {
            $this->assertStringNotContainsString('joao@cliente.com', $e->getMessage());
            $this->assertStringContainsString('código 1', $e->getMessage());
            $this->assertStringContainsString('log', $e->getMessage());
        }

        // O detalhe vai para o log (que só quem opera o servidor lê).
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => str_contains((string) ($context['stderr'] ?? ''), 'COPY users'))->once();
    }

    public function test_restore_com_timeout_vira_rejected(): void
    {
        Process::fake(function (PendingProcess $process) {
            throw new ProcessTimedOutException(new SymfonyTimeout(new SymfonyProcess((array) $process->command), SymfonyTimeout::TYPE_GENERAL), new FakeProcessResult);
        });

        try {
            $this->side->restore($this->database, '/tmp/arquivo.dump');
            $this->fail('devia lançar RestoreRejected');
        } catch (RestoreRejected $e) {
            $this->assertStringContainsString('passou de', $e->getMessage());
        }
    }

    public function test_restore_registra_no_log_o_codigo_e_o_stderr_aparado_sem_a_senha(): void
    {
        $this->useSecretPassword();
        Log::spy();
        Process::fake(fn (PendingProcess $process) => Process::result('', '  pg_restore: erro com a senha '.self::PASSWORD."  \n", 3));

        try {
            $this->side->restore($this->database, '/tmp/arquivo.dump');
            $this->fail('devia lançar RestoreRejected');
        } catch (RestoreRejected $e) {
            $this->assertSame('O pg_restore falhou (código 3). O detalhe está no log do app.', $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->with('pg_restore falhou na restauração do banco', ['exit' => 3, 'stderr' => 'pg_restore: erro com a senha ***'])->once();
    }

    public function test_restore_sem_codigo_de_saida_registra_zero(): void
    {
        Log::spy();
        $result = Mockery::mock(ProcessResult::class);
        $result->shouldReceive('failed')->andReturn(true);
        $result->shouldReceive('exitCode')->andReturn(null);
        $result->shouldReceive('errorOutput')->andReturn('');
        Process::fake(fn (PendingProcess $process) => $result);

        try {
            $this->side->restore($this->database, '/tmp/arquivo.dump');
            $this->fail('devia lançar RestoreRejected');
        } catch (RestoreRejected $e) {
            $this->assertStringContainsString('(código 0)', $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $context === ['exit' => 0, 'stderr' => ''])->once();
    }

    public function test_restore_com_timeout_diz_quantos_minutos_foram(): void
    {
        config(['backup.restore.staging_timeout' => 3600]);
        Process::fake(function (PendingProcess $process) {
            throw new ProcessTimedOutException(new SymfonyTimeout(new SymfonyProcess((array) $process->command), SymfonyTimeout::TYPE_GENERAL), new FakeProcessResult);
        });

        try {
            $this->side->restore($this->database, '/tmp/arquivo.dump');
            $this->fail('devia lançar RestoreRejected');
        } catch (RestoreRejected $e) {
            $this->assertSame('O pg_restore passou de 60 minutos e foi interrompido.', $e->getMessage());
        }
    }

    public function test_restore_usa_o_sslmode_da_conexao_ou_prefer_quando_vazio(): void
    {
        Process::fake(fn (PendingProcess $process) => Process::result('', '', 0));

        foreach (['require' => 'require', '' => 'prefer'] as $configured => $expected) {
            $side = new SideDatabase($this->adminWith(['sslmode' => (string) $configured]));

            $side->restore($this->database, '/tmp/arquivo.dump');

            Process::assertRan(fn (PendingProcess $process): bool => ($process->environment['PGSSLMODE'] ?? null) === $expected);
        }
    }

    public function test_restore_recusa_nome_de_banco_invalido(): void
    {
        Process::fake();

        $this->expectException(\InvalidArgumentException::class);

        $this->side->restore('a; drop database x', '/tmp/arquivo.dump');
    }

    public function test_verify_passa_com_esquema_e_admin_ativo(): void
    {
        $this->schema();

        $this->side->verify($this->database);

        $this->addToAssertionCount(1);
    }

    public function test_verify_nao_deixa_conexao_aberta_no_banco_novo(): void
    {
        // Achado na prova real: a conexão aberta impedia o renome do banco novo na troca.
        $this->schema();

        $this->side->verify($this->database);

        $this->assertArrayNotHasKey('pgsql_side', DB::getConnections());
        $this->assertSame(0, $this->clientSessionsAfterWaiting());
    }

    public function test_espera_de_sessoes_enxerga_conexao_deixada_aberta(): void
    {
        // Prova que a espera acima não é vacuosa: com a conexão aberta de propósito, a contagem não zera.
        $this->schema();
        $this->admin->connectionTo($this->database, 'pgsql_side')->select('select 1');

        $this->assertGreaterThan(0, $this->clientSessionsAfterWaiting(0.3));

        $this->admin->forget('pgsql_side');
    }

    /** O servidor leva alguns ms para encerrar o processo depois que o cliente desconecta; autovacuum não conta. */
    private function clientSessionsAfterWaiting(float $seconds = 2.0): int
    {
        $deadline = microtime(true) + $seconds;

        do {
            $row = $this->admin->connection()->selectOne("select count(*) as total from pg_stat_activity where datname = ? and backend_type = 'client backend'", [$this->database]);
            if ((int) $row->total === 0) {
                return 0;
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        return (int) $row->total;
    }

    /** @return array<string, array{string}> */
    public static function objetosEstranhos(): array
    {
        return [
            'função' => ['create function pwn() returns int language sql as \'select 1\''],
            'gatilho' => ['create function trg() returns trigger language plpgsql as \'begin return new; end\'; create trigger t before insert on settings for each row execute function trg()'],
            'visão' => ['create view v as select 1 as x'],
            'regra' => ['create rule r as on insert to settings do also select 1'],
            'extensão que o sistema não usa' => ['create extension pgcrypto'],
        ];
    }

    #[DataProvider('objetosEstranhos')]
    public function test_verify_recusa_objeto_que_o_sistema_nao_usa(string $sql): void
    {
        // A TOC só mostra rótulos; o catálogo do banco restaurado mostra o que de fato foi criado.
        $this->schema();
        $this->admin->connectionTo($this->database, 'pgsql_side')->unprepared($sql);

        try {
            $this->side->verify($this->database);
            $this->fail('devia lançar RestoreRejected');
        } catch (RestoreRejected $e) {
            $this->assertStringContainsString('objetos que este sistema não usa', $e->getMessage());
        }
    }

    public function test_verify_aceita_a_extensao_pg_trgm_do_sistema(): void
    {
        $this->schema();
        $this->admin->connectionTo($this->database, 'pgsql_side')->unprepared('create extension pg_trgm');

        $this->side->verify($this->database);

        $this->addToAssertionCount(1);
    }

    public function test_verify_recusa_sem_admin_ativo(): void
    {
        $this->schema(admin: false);

        $this->expectException(RestoreRejected::class);
        $this->expectExceptionMessage('administrador ativo');

        $this->side->verify($this->database);
    }

    public function test_verify_recusa_migracao_desconhecida(): void
    {
        $this->schema(migration: '2099_01_01_000000_do_futuro');

        $this->expectException(RestoreRejected::class);
        $this->expectExceptionMessage('versão mais nova');

        $this->side->verify($this->database);
    }

    public function test_verify_cita_a_versao_do_backup_na_migracao_desconhecida(): void
    {
        $this->schema(migration: '2099_01_01_000000_do_futuro');

        $this->expectException(RestoreRejected::class);
        $this->expectExceptionMessage('Este backup foi feito numa versão mais nova (0.4.0). Atualize o sistema para essa versão antes de restaurar.');

        $this->side->verify($this->database, '0.4.0');
    }

    public function test_verify_recusa_nome_de_banco_invalido(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->side->verify('a; drop database x');
    }

    public function test_verify_que_recusa_tambem_fecha_a_conexao_com_o_banco_novo(): void
    {
        $this->schema(admin: false);

        try {
            $this->side->verify($this->database);
            $this->fail('devia lançar RestoreRejected');
        } catch (RestoreRejected) {
            $this->addToAssertionCount(1);
        }

        $this->assertArrayNotHasKey('pgsql_side', DB::getConnections());
    }

    public function test_verify_aceita_backup_de_versao_conhecida_mesmo_com_versao_informada(): void
    {
        $this->schema();

        $this->side->verify($this->database, '0.4.0');

        $this->addToAssertionCount(1);
    }

    public function test_verify_lista_as_tabelas_que_faltam_na_mensagem(): void
    {
        $this->schema(withTickets: false);

        try {
            $this->side->verify($this->database);
            $this->fail('devia lançar RestoreRejected');
        } catch (RestoreRejected $e) {
            $this->assertSame('O banco restaurado não tem as tabelas esperadas: tickets.', $e->getMessage());
        }
    }

    public function test_verify_lista_so_as_tres_primeiras_migracoes_desconhecidas(): void
    {
        $this->schema(migration: '2099_01_01_000001_a');
        $db = $this->admin->connectionTo($this->database, 'pgsql_side');

        foreach (['b', 'c', 'd'] as $i => $name) {
            $db->insert('insert into migrations (migration, batch) values (?, 1)', ['2099_01_01_00000'.($i + 2).'_'.$name]);
        }

        try {
            $this->side->verify($this->database);
            $this->fail('devia lançar RestoreRejected');
        } catch (RestoreRejected $e) {
            $this->assertSame('O backup é de uma versão mais nova do sistema (migrações desconhecidas: 2099_01_01_000001_a, 2099_01_01_000002_b, 2099_01_01_000003_c).', $e->getMessage());
        }
    }

    public function test_verify_sem_linha_na_contagem_de_objetos_nao_recusa_o_banco(): void
    {
        $this->schema();

        $this->sideAnswering(['pg_proc' => []])->verify($this->database);

        $this->addToAssertionCount(1);
    }

    public function test_verify_com_contagem_de_objetos_nao_numerica_ou_fracionada_nao_recusa_o_banco(): void
    {
        $this->schema();

        foreach ([[['total' => 'abc']], [['total' => '0.5']]] as $rows) {
            $this->sideAnswering(['pg_proc' => $rows])->verify($this->database);
        }

        $this->addToAssertionCount(1);
    }

    public function test_verify_recusa_quando_a_contagem_de_admins_nao_vem_ou_nao_e_inteira(): void
    {
        $this->schema();

        foreach ([[], [['total' => 'abc']], [['total' => '1e999']], [['total' => '0']]] as $rows) {
            try {
                $this->sideAnswering(['count(*) as total from users' => $rows])->verify($this->database);
                $this->fail('devia lançar RestoreRejected');
            } catch (RestoreRejected $e) {
                $this->assertStringContainsString('administrador ativo', $e->getMessage());
            }
        }
    }

    public function test_verify_ignora_nome_de_tabela_que_nao_e_escalar(): void
    {
        $this->schema();
        $tables = array_map(fn (string $name): array => ['table_name' => $name], ['users', 'tickets', 'messages', 'settings', 'migrations']);

        $this->sideAnswering(['information_schema.tables' => [...$tables, ['table_name' => ['x']]]])->verify($this->database);

        $this->addToAssertionCount(1);
    }

    public function test_verify_trata_nome_de_migracao_que_nao_e_escalar_como_desconhecido(): void
    {
        $this->schema();

        $this->expectException(RestoreRejected::class);
        $this->expectExceptionMessage('(migrações desconhecidas: )');

        $this->sideAnswering(['select migration from migrations' => [['migration' => ['x']]]])->verify($this->database);
    }

    /** @param  array<string, string>  $override */
    private function adminWith(array $override): AdminDatabase
    {
        return new class($override) extends AdminDatabase
        {
            /** @param  array<string, string>  $override */
            public function __construct(private readonly array $override) {}

            public function settings(): array
            {
                return [...parent::settings(), ...$this->override];
            }
        };
    }

    /**
     * Um SideDatabase cujas consultas de verificação que casam com o trecho do SQL respondem as linhas combinadas; o resto vai ao Postgres.
     *
     * @param  array<string, list<array<string, mixed>>>  $answers
     */
    private function sideAnswering(array $answers): SideDatabase
    {
        return new SideDatabase(new class($answers) extends AdminDatabase
        {
            /** @param  array<string, list<array<string, mixed>>>  $answers */
            public function __construct(private readonly array $answers) {}

            public function query(Connection $db, string $sql, array $bindings = []): array
            {
                foreach ($this->answers as $part => $rows) {
                    if (str_contains($sql, $part)) {
                        return $rows;
                    }
                }

                return parent::query($db, $sql, $bindings);
            }
        });
    }

    public function test_verify_recusa_tabela_faltando(): void
    {
        $this->schema(withTickets: false);

        $this->expectException(RestoreRejected::class);
        $this->expectExceptionMessage('tickets');

        $this->side->verify($this->database);
    }
}
