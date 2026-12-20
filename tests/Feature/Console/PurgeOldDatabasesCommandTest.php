<?php

namespace Tests\Feature\Console;

use App\Services\Backup\Restore\AdminDatabase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\LocksAdminDatabases;
use Tests\Concerns\UsesOwnActiveDatabase;
use Tests\TestCase;

use function substr_count;
use function time;
use function touch;

/** Postgres de verdade, com bancos descartáveis derivados do nome do banco de teste (a suíte paralela dá um a cada processo). */
class PurgeOldDatabasesCommandTest extends TestCase
{
    use LocksAdminDatabases;
    use UsesOwnActiveDatabase;

    private AdminDatabase $admin;

    /** @var list<string> */
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->useOwnActiveDatabase();
        config(['app.display_timezone' => 'America/Sao_Paulo']);
        $this->admin = new AdminDatabase;
        $this->lockAdminDatabases();
        $this->dropAdminDatabaseLeftovers();
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $name) {
            DB::connection('pgsql_admin')->statement('DROP DATABASE IF EXISTS "'.$name.'" WITH (FORCE)');
        }

        $this->unlockAdminDatabases();
        parent::tearDown();
    }

    private function make(string $name): string
    {
        $this->admin->create($name);

        return $this->created[] = $name;
    }

    private function lockHolders(): int
    {
        // A trava é exclusiva: só quem a detém aparece como concedida; os outros processos da suíte esperam sem `granted`.
        return (int) DB::connection()->scalar(
            "select count(*) from pg_locks where locktype = 'advisory' and granted and objsubid = 1 and classid::bigint = ((hashtext('tests:admin-databases')::bigint >> 32) & 4294967295) and objid::bigint = (hashtext('tests:admin-databases')::bigint & 4294967295)"
        );
    }

    public function test_a_trava_dos_testes_sobrevive_ao_comando(): void
    {
        $this->assertSame(1, $this->lockHolders());

        $this->artisan('app:purge-old-databases')->assertSuccessful();

        $this->assertSame(1, $this->lockHolders());
    }

    public function test_apaga_so_os_antes_com_mais_de_7_dias(): void
    {
        $active = $this->admin->active();
        $old = $this->make(AdminDatabase::archiveName($active, CarbonImmutable::now()->subDays(8)));
        $older = $this->make(AdminDatabase::archiveName($active, CarbonImmutable::now()->subDays(30)));
        $recent = $this->make(AdminDatabase::archiveName($active, CarbonImmutable::now()->subDays(6)));

        $this->artisan('app:purge-old-databases')->expectsOutputToContain('Bancos guardados apagados: 2')->assertSuccessful();

        $this->assertFalse($this->admin->exists($old));
        $this->assertFalse($this->admin->exists($older));
        $this->assertTrue($this->admin->exists($recent));
    }

    public function test_nunca_apaga_o_banco_ativo_nem_banco_de_nome_diferente(): void
    {
        $active = $this->admin->active();
        $staging = $this->make(AdminDatabase::stagingName($active, CarbonImmutable::now()->subHour()));
        $strange = $this->make($active.'_antes_abc');
        $other = $this->make($active.'_outro_202001010000');

        $this->artisan('app:purge-old-databases')->assertSuccessful();

        $this->assertTrue($this->admin->exists($active));
        $this->assertTrue($this->admin->exists($staging));
        $this->assertTrue($this->admin->exists($strange));
        $this->assertTrue($this->admin->exists($other));
    }

    public function test_sem_nada_a_apagar_sai_com_sucesso(): void
    {
        Artisan::call('app:purge-old-databases');

        $this->assertSame(3, substr_count(Artisan::output(), 'apagados: 0'), 'guardados, órfãos e enviados abandonados, todos em zero');
    }

    public function test_apaga_banco_de_restauracao_orfao_com_mais_de_1_dia_e_mantem_o_recente(): void
    {
        $active = $this->admin->active();
        $orphan = $this->make(AdminDatabase::stagingName($active, CarbonImmutable::now()->subDays(2)));
        $recent = $this->make(AdminDatabase::stagingName($active, CarbonImmutable::now()->subHours(2)));

        $this->artisan('app:purge-old-databases')->expectsOutputToContain('órfãos apagados: 1')->assertSuccessful();

        $this->assertFalse($this->admin->exists($orphan));
        $this->assertTrue($this->admin->exists($recent));
    }

    public function test_apaga_arquivo_enviado_e_abandonado_ha_mais_de_1_dia(): void
    {
        Storage::fake('backups');
        Storage::disk('backups')->put('restauracao/velho.dump', 'x');
        Storage::disk('backups')->put('restauracao/novo.dump', 'x');
        touch(Storage::disk('backups')->path('restauracao/velho.dump'), time() - 2 * 86400);

        $this->artisan('app:purge-old-databases')->expectsOutputToContain('abandonados apagados: 1')->assertSuccessful();

        Storage::disk('backups')->assertMissing('restauracao/velho.dump');
        Storage::disk('backups')->assertExists('restauracao/novo.dump');
    }
}
