<?php

namespace Tests\Feature\Seeders;

use App\Enums\SectorStatus;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Media\MediaDisk;
use App\Services\Setup\DefaultSectors;
use App\Settings\SettingStore;
use Database\Seeders\AmbienteDeTesteSeeder;
use Database\Seeders\Cenarios\UsuariosDeTeste;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use ReflectionClass;
use RuntimeException;
use Tests\TestCase;

use function basename;
use function glob;
use function str_replace;

class AmbienteDeTesteSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_o_seed_nao_grava_no_disco_de_midia_real(): void
    {
        $this->assertStringContainsString('storage/framework/testing/', str_replace('\\', '/', MediaDisk::get()->path('seed')));
    }

    public function test_cria_os_usuarios_de_teste(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $admin = User::query()->where('email', AmbienteDeTesteSeeder::ADMIN_EMAIL)->firstOrFail();
        $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();

        $this->assertSame(Sector::query()->count(), $admin->sectors()->count());
        $this->assertSame(2, $atendente->sectors()->count());
        $this->assertTrue($atendente->active);
        $this->assertTrue(Hash::check(AmbienteDeTesteSeeder::SENHA, $atendente->password));
        $this->assertTrue(Hash::check(AmbienteDeTesteSeeder::SENHA, $admin->password));
    }

    public function test_usuarios_de_teste_sozinho_tem_setores(): void
    {
        $this->seed(UsuariosDeTeste::class);

        $admin = User::query()->where('email', AmbienteDeTesteSeeder::ADMIN_EMAIL)->firstOrFail();
        $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();
        $this->assertGreaterThan(2, Sector::query()->count());
        $this->assertSame(Sector::query()->count(), $admin->sectors()->count());
        $this->assertSame(2, $atendente->sectors()->count());
    }

    public function test_usuarios_de_teste_sozinho_cria_setores_mesmo_com_a_marca(): void
    {
        SettingStore::put(DefaultSectors::MARK, true);

        $this->seed(UsuariosDeTeste::class);

        $this->assertEqualsCanonicalizing(DefaultSectors::NAMES, Sector::query()->where('status', SectorStatus::ATIVO)->pluck('name')->all());
        $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();
        $this->assertSame(2, $atendente->sectors()->where('status', SectorStatus::ATIVO)->count());
    }

    public function test_usuarios_de_teste_reativa_setor_apagado_ou_desativado_pelo_nome(): void
    {
        SettingStore::put(DefaultSectors::MARK, true);
        Sector::factory()->create(['name' => 'Vendas', 'status' => SectorStatus::DESATIVADO])->delete();
        Sector::factory()->create(['name' => 'SAC', 'status' => SectorStatus::DESATIVADO]);

        $this->seed(UsuariosDeTeste::class);

        $this->assertEqualsCanonicalizing(DefaultSectors::NAMES, Sector::query()->where('status', SectorStatus::ATIVO)->pluck('name')->all());
        $this->assertSame(5, Sector::withTrashed()->count());
    }

    public function test_alertas_do_sino_gravam_so_no_banco_sem_broadcast(): void
    {
        Event::fake([BroadcastNotificationCreated::class]);

        $this->seed(AmbienteDeTesteSeeder::class);

        Event::assertNotDispatched(BroadcastNotificationCreated::class);
        $this->assertSame(3, User::query()->where('email', AmbienteDeTesteSeeder::ADMIN_EMAIL)->firstOrFail()->notifications()->count());
    }

    public function test_rodar_duas_vezes_nao_duplica_usuarios_nem_canais_nem_o_cartao_com_detalhes(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);
        $this->seed(AmbienteDeTesteSeeder::class);

        $this->assertSame(1, User::query()->where('email', AmbienteDeTesteSeeder::ADMIN_EMAIL)->count());
        $this->assertSame(1, User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->count());
        $this->assertSame(2, Channel::query()->count());
        $this->assertSame(1, Ticket::query()->whereNotNull('sla_alarm_muted_at')->count());
    }

    public function test_recusa_rodar_em_producao(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        try {
            $this->app->make(AmbienteDeTesteSeeder::class)->run();
            $this->fail('Deveria recusar em produção.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('local', $e->getMessage());
        }

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Sector::query()->count());
    }

    public function test_cada_cenario_recusa_rodar_em_producao(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        foreach (glob(database_path('seeders/Cenarios/*.php')) as $arquivo) {
            $classe = (new ReflectionClass(UsuariosDeTeste::class))->getNamespaceName().'\\'.basename($arquivo, '.php');
            try {
                $this->app->make($classe)->run();
                $this->fail($classe.' deveria recusar em produção.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('local', $e->getMessage(), $classe);
            }
        }

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Channel::query()->count());
        $this->assertSame(0, Ticket::query()->count());
    }
}
