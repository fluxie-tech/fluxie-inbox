<?php

namespace Tests\Feature\Domain;

use App\Enums\SectorStatus;
use App\Models\Sector;
use App\Services\Setup\DefaultSectors;
use App\Settings\SettingStore;
use Database\Seeders\SectorSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

use function str_contains;

class DefaultSectorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_instalacao_nova_cria_os_cinco_na_ordem_do_menu_e_ativos(): void
    {
        $this->assertTrue(DefaultSectors::install());

        $sectors = Sector::query()->orderBy('menu_order')->get();
        $this->assertSame(['Vendas', 'Financeiro', 'Comercial', 'SAC', 'Diretoria'], $sectors->pluck('name')->all());
        $this->assertSame([1, 2, 3, 4, 5], $sectors->pluck('menu_order')->all());
        $this->assertSame([SectorStatus::ATIVO], $sectors->pluck('status')->unique()->values()->all());
        $this->assertTrue((bool) SettingStore::get('sectors.defaults_loaded'));
    }

    public function test_segunda_chamada_nao_recria_o_que_foi_apagado(): void
    {
        DefaultSectors::install();
        Sector::query()->where('name', 'SAC')->firstOrFail()->delete();

        $this->assertFalse(DefaultSectors::install());

        $this->assertSame(4, Sector::query()->count());
        $this->assertSame(0, Sector::query()->where('name', 'SAC')->count());
    }

    public function test_banco_com_setores_so_grava_a_marca_e_nao_duplica(): void
    {
        Sector::factory()->create(['name' => 'Vendas', 'menu_order' => 1]);

        $this->assertTrue(DefaultSectors::install());

        $this->assertSame(1, Sector::query()->count());
        $this->assertTrue((bool) SettingStore::get('sectors.defaults_loaded'));
    }

    public function test_setor_so_apagado_conta_como_ja_instalado(): void
    {
        Sector::factory()->create()->delete();

        DefaultSectors::install();

        $this->assertSame(0, Sector::query()->count());
    }

    public function test_seeder_usa_o_mesmo_caminho_e_continua_idempotente(): void
    {
        $this->seed(SectorSeeder::class);
        $this->seed(SectorSeeder::class);

        $this->assertSame(5, Sector::query()->count());
    }

    /** Dois processos chegam juntos: o outro grava a marca entre a primeira leitura e a trava, e este não cria nada. */
    public function test_marca_gravada_por_outro_processo_enquanto_espera_a_trava_nao_cria_nada(): void
    {
        $gravou = false;
        DB::listen(function ($query) use (&$gravou): void {
            if (! $gravou && str_contains($query->sql, 'pg_advisory_xact_lock')) {
                $gravou = true;
                SettingStore::put(DefaultSectors::MARK, true);
            }
        });

        $this->assertFalse(DefaultSectors::install());

        $this->assertTrue($gravou);
        $this->assertSame(0, Sector::query()->count());
    }

    public function test_nao_ha_mais_tarefa_agendada_de_padroes(): void
    {
        $descricoes = collect(app(Schedule::class)->events())->map(fn (Event $e): ?string => $e->description);

        $this->assertFalse($descricoes->contains('install-default-sectors'));
    }
}
