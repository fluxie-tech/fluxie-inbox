<?php

namespace Tests\Feature\History;

use App\Enums\UserRole;
use App\Livewire\History\Index;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** O período do Histórico: de qual preset as datas da URL vêm, o que cada preset grava no `De` e quando a lista volta à página 1. */
class HistoryPeriodTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-11 15:00:00');
    }

    /** @param  array<string, mixed>  $params */
    private function page(array $params = []): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Index::class, $params);
    }

    private function daysAgo(int $days): string
    {
        return CarbonImmutable::now(config()->string('app.display_timezone'))->subDays($days)->toDateString();
    }

    /** @return array<string, array{int|null, string|null, string}> */
    public static function datasDaUrl(): array
    {
        return [
            'hoje' => [0, null, 'hoje'],
            '7 dias' => [7, null, '7'],
            '30 dias' => [30, null, '30'],
            'seis dias é personalizado' => [6, null, 'custom'],
            'oito dias é personalizado' => [8, null, 'custom'],
            '29 dias é personalizado' => [29, null, 'custom'],
            '31 dias é personalizado' => [31, null, 'custom'],
            'com data final é personalizado mesmo no preset' => [7, '2026-12-11', 'custom'],
        ];
    }

    #[DataProvider('datasDaUrl')]
    public function test_o_preset_vem_das_datas_da_url(int $dias, ?string $to, string $esperado): void
    {
        $params = ['from' => $this->daysAgo($dias)] + ($to === null ? [] : ['to' => $to]);

        $this->page($params)->assertSet('period', $esperado);
    }

    /** @return array<string, array{string, int}> */
    public static function presets(): array
    {
        return ['hoje' => ['hoje', 0], '7 dias' => ['7', 7], '30 dias' => ['30', 30]];
    }

    #[DataProvider('presets')]
    public function test_escolher_o_preset_grava_o_de_e_limpa_o_ate(string $period, int $dias): void
    {
        $this->page(['from' => '2026-01-01', 'to' => '2026-02-01'])
            ->set('period', $period)
            ->assertSet('from', $this->daysAgo($dias))
            ->assertSet('to', '')
            ->assertSet('period', $period);
    }

    public function test_periodo_desconhecido_vira_personalizado_e_nao_mexe_nas_datas(): void
    {
        $this->page(['from' => '2026-01-01', 'to' => '2026-02-01'])
            ->set('period', 'xyz')
            ->assertSet('period', 'custom')
            ->assertSet('from', '2026-01-01')
            ->assertSet('to', '2026-02-01');
    }

    /** @return array<string, array{string, string|int}> */
    public static function filtrosQueVoltamParaAPrimeiraPagina(): array
    {
        return [
            'busca' => ['q', 'maria'],
            'de' => ['from', '2026-01-01'],
            'até' => ['to', '2026-02-01'],
            'setor' => ['sectorId', 999999],
            'atendente' => ['userId', 999999],
            'motivo' => ['outcome', '999999'],
            'contato' => ['contactId', 999999],
        ];
    }

    #[DataProvider('filtrosQueVoltamParaAPrimeiraPagina')]
    public function test_mudar_o_filtro_volta_para_a_primeira_pagina(string $campo, string|int $valor): void
    {
        $this->page()->call('gotoPage', 2)->assertSet('paginators.page', 2)->set($campo, $valor)->assertSet('paginators.page', 1);
    }

    public function test_limpar_os_filtros_volta_para_a_primeira_pagina(): void
    {
        $this->page()->call('gotoPage', 2)->assertSet('paginators.page', 2)->call('clearFilters')->assertSet('paginators.page', 1);
    }

    /** @return array<string, array{array<string, string>, int}> */
    public static function maisFiltrosPelaUrl(): array
    {
        return [
            'só o De fora do padrão' => [['from' => '2026-01-01'], 1],
            'só o Até' => [['to' => '2026-12-01'], 1],
            'sem data fora do padrão' => [[], 0],
        ];
    }

    /** @param  array<string, string>  $params */
    #[DataProvider('maisFiltrosPelaUrl')]
    public function test_mais_filtros_conta_as_datas_do_personalizado_vindas_da_url(array $params, int $esperado): void
    {
        $this->assertSame($esperado, $this->page($params)->viewData('moreFilters'));
    }

    public function test_quem_ve_todos_os_setores_filtra_por_atendente_com_o_id_certo(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Atendente']);
        $html = $this->page()->html();

        $this->assertMatchesRegularExpression('/value="'.$ana->id.'"\s+wire:key="'.$ana->id.'"\s*>Ana Atendente</', $html);
    }

    public function test_contato_inexistente_na_url_nao_quebra_a_tela(): void
    {
        $this->assertNull($this->page(['contactId' => 999999])->assertOk()->viewData('filteredContact'));
    }
}
