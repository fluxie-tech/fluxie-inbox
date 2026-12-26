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

    /** @return array<string, array{int|null, string|null, string, int}> dias atrás do De, Até, preset e quantos "Mais filtros" */
    public static function datasDaUrl(): array
    {
        return [
            'sem datas' => [null, null, '30', 0],
            'hoje' => [0, null, 'hoje', 0],
            '7 dias' => [7, null, '7', 0],
            'seis dias é personalizado' => [6, null, 'custom', 1],
            'só com data final é personalizado' => [null, '2026-12-11', 'custom', 1],
        ];
    }

    #[DataProvider('datasDaUrl')]
    public function test_o_preset_vem_das_datas_da_url(?int $dias, ?string $to, string $esperado, int $maisFiltros): void
    {
        $page = $this->page(($dias === null ? [] : ['from' => $this->daysAgo($dias)]) + ($to === null ? [] : ['to' => $to]));

        $page->assertSet('period', $esperado);
        $this->assertSame($maisFiltros, $page->viewData('moreFilters'));
    }

    public function test_mudar_o_filtro_volta_para_a_primeira_pagina(): void
    {
        $page = $this->page();

        foreach (['q' => 'maria', 'from' => '2026-01-01', 'to' => '2026-02-01', 'sectorId' => 999999, 'userId' => 999999, 'outcome' => '999999', 'contactId' => 999999] as $campo => $valor) {
            $page->call('gotoPage', 2)->set($campo, $valor);
            $this->assertSame(1, $page->get('paginators.page'), $campo);
        }
    }

    public function test_contato_inexistente_na_url_nao_quebra_a_tela(): void
    {
        $this->assertNull($this->page(['contactId' => 999999])->assertOk()->viewData('filteredContact'));
    }
}
