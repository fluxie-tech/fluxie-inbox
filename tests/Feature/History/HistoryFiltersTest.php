<?php

namespace Tests\Feature\History;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\History\Index;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_keys;
use function in_array;

/** Os filtros do Histórico ficam numa linha visível e aplicam na hora: o padrão não conta como ativo, "Limpar filtros" volta ao padrão. */
class HistoryFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Meio-dia em São Paulo: com o relógio real, perto da meia-noite local o ticket de um minuto atrás já é de ontem.
        $this->travelTo('2026-12-11 15:00:00');
    }

    private function page(UserRole $role = UserRole::ADMIN, array $params = []): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => $role]))->test(Index::class, $params);
    }

    private function defaultFrom(): string
    {
        return CarbonImmutable::now(config()->string('app.display_timezone'))->subDays(30)->toDateString();
    }

    public function test_com_os_padroes_nao_ha_filtro_ativo(): void
    {
        $page = $this->page();

        $this->assertSame($this->defaultFrom(), $page->get('from'));
        $this->assertSame(0, $page->viewData('activeFilters'));
        $page->assertDontSee('Limpar filtros');
    }

    public function test_cada_campo_fora_do_padrao_conta_um(): void
    {
        $sector = Sector::factory()->create();

        $this->assertSame(1, $this->page()->set('to', '2026-11-30')->viewData('activeFilters'));
        $this->assertSame(1, $this->page()->set('from', '2026-01-01')->viewData('activeFilters'));
        $this->assertSame(2, $this->page()->set('to', '2026-11-30')->set('sectorId', $sector->id)->viewData('activeFilters'));
        $this->assertSame(3, $this->page()->set('sectorId', $sector->id)->set('outcome', (string) CloseReason::query()->value('id'))->set('userId', User::factory()->create()->id)->viewData('activeFilters'));
    }

    /** Link cortado ou digitado errado: a tela abre como se a data não estivesse na URL. */
    #[DataProvider('datasInvalidas')]
    public function test_data_invalida_e_ignorada(string $date): void
    {
        $this->actingAs(User::factory()->admin()->create())->get("/historico?from={$date}&to={$date}")->assertOk();

        $page = Livewire::withQueryParams(['from' => $date, 'to' => $date])->test(Index::class);
        $this->assertSame([$this->defaultFrom(), '', '30', 0], [$page->get('from'), $page->get('to'), $page->get('period'), $page->viewData('activeFilters')]);

        $page->set('from', $date)->set('to', $date);
        $this->assertSame(['', ''], [$page->get('from'), $page->get('to')]);
    }

    /** @return array<string, array{string}> */
    public static function datasInvalidas(): array
    {
        return [
            'texto' => ['abc'],
            'link cortado' => ['2026-12-'],
            'mês 13' => ['2026-13-45'],
            'dia que não existe' => ['2026-02-30'],
            'ano que o banco recusa' => ['0000-01-01'],
        ];
    }

    public function test_limpar_filtros_so_aparece_com_filtro_ativo(): void
    {
        $sector = Sector::factory()->create();

        $this->page()->assertDontSee('Limpar filtros')->set('sectorId', $sector->id)->assertSee('Limpar filtros');
    }

    /** Cada preset filtra a lista; "Personalizado" com datas dá o mesmo resultado do De/Até de antes. */
    #[DataProvider('periodos')]
    public function test_o_periodo_filtra_a_lista(string $period, array $visible): void
    {
        $channel = Channel::factory()->create();
        $dias = ['Bia Agora' => 0, 'Tres Dias' => 3, 'Vinte Dias' => 20, 'Quarenta Dias' => 40];

        foreach ($dias as $name => $ago) {
            Ticket::factory()->create([
                'channel_id' => $channel->id,
                'contact_id' => Contact::factory()->create(['name' => $name])->id,
                'status' => TicketStatus::ENCERRADO,
                'closed_at' => now()->subDays($ago)->subMinute(),
            ]);
        }

        $page = $this->page()->set('period', $period);

        if ($period === 'custom') {
            $page->set('from', now()->subDays(25)->toDateString())->set('to', now()->subDays(2)->toDateString());
        }

        foreach (array_keys($dias) as $name) {
            in_array($name, $visible, true) ? $page->assertSee($name) : $page->assertDontSee($name);
        }
    }

    /** @return array<string, array{string, list<string>}> */
    public static function periodos(): array
    {
        return [
            'hoje' => ['hoje', ['Bia Agora']],
            '7 dias' => ['7', ['Bia Agora', 'Tres Dias']],
            '30 dias' => ['30', ['Bia Agora', 'Tres Dias', 'Vinte Dias']],
            'personalizado' => ['custom', ['Tres Dias', 'Vinte Dias']],
        ];
    }

    /** Link antigo (De e Até na URL) abre filtrado e o seletor mostra "Personalizado"; sem datas, mostra o preset. */
    public function test_o_link_com_as_datas_na_url_abre_filtrado_e_em_personalizado(): void
    {
        $this->assertSame('custom', $this->page(params: ['from' => '2026-01-01', 'to' => '2026-01-31'])->get('period'));
        $this->assertSame('30', $this->page()->get('period'));
        $this->assertSame('hoje', $this->page(params: ['from' => now(config()->string('app.display_timezone'))->toDateString()])->get('period'));
    }

    /** Vindo de "Ver todos" de um contato não há janela padrão: `De` vazio é o padrão e qualquer data conta. */
    public function test_com_contato_o_padrao_de_de_e_vazio(): void
    {
        $contact = Contact::factory()->create();
        $page = $this->page(params: ['contactId' => $contact->id]);

        $this->assertSame('', $page->get('from'));
        $this->assertSame(0, $page->viewData('activeFilters'));
        $this->assertSame(1, $page->set('from', '2026-01-01')->viewData('activeFilters'));
    }

    /** O número de "Mais filtros" conta só o que fica dentro dele (datas do Personalizado, setor, atendente, motivo): busca e preset do período não entram. */
    #[DataProvider('maisFiltros')]
    public function test_mais_filtros_conta_so_o_que_fica_recolhido(array $state, int $expected): void
    {
        $sector = Sector::factory()->create();
        $page = $this->page();

        foreach ($state as $name => $value) {
            $page->set($name, match ($value) {
                'setor' => $sector->id,
                'motivo' => (string) CloseReason::query()->value('id'),
                default => $value,
            });
        }

        $this->assertSame($expected, $page->viewData('moreFilters'));
    }

    /** @return array<string, array{array<string, mixed>, int}> */
    public static function maisFiltros(): array
    {
        return [
            'nenhum' => [[], 0],
            'busca e preset não contam' => [['q' => 'maria', 'period' => '7'], 0],
            'setor' => [['sectorId' => 'setor'], 1],
            'setor e motivo' => [['sectorId' => 'setor', 'outcome' => 'motivo'], 2],
            'datas do personalizado contam uma vez' => [['period' => 'custom', 'from' => '2026-01-01', 'to' => '2026-01-31'], 1],
        ];
    }

    public function test_limpar_volta_ao_padrao_e_zera_o_resto_e_a_pagina(): void
    {
        $sector = Sector::factory()->create();

        $page = $this->page()->set('from', '2026-01-01')->set('to', '2026-11-30')->set('sectorId', $sector->id)->set('outcome', (string) CloseReason::query()->value('id'))
            ->call('clearFilters');

        $this->assertSame($this->defaultFrom(), $page->get('from'));
        $page->assertSet('to', '')->assertSet('sectorId', null)->assertSet('outcome', '')->assertSet('userId', null);
        $this->assertSame(0, $page->viewData('activeFilters'));
    }

    public function test_limpar_nao_apaga_o_filtro_de_contato_nem_a_busca(): void
    {
        $contact = Contact::factory()->create();

        $this->page(params: ['contactId' => $contact->id])->set('q', 'maria')->set('to', '2026-11-30')->call('clearFilters')
            ->assertSet('contactId', $contact->id)->assertSet('q', 'maria')->assertSet('from', '');
    }

    public function test_o_filtro_de_atendente_so_vale_para_quem_ve_todos_os_setores(): void
    {
        $sector = Sector::factory()->create();
        $channel = Channel::factory()->create();
        $mine = User::factory()->create();
        $mine->sectors()->attach($sector);
        $other = User::factory()->create();

        foreach ([['Do Outro', $other], ['Do Meu', $mine]] as [$name, $assignee]) {
            Ticket::factory()->create([
                'channel_id' => $channel->id, 'sector_id' => $sector->id, 'assigned_user_id' => $assignee->id,
                'contact_id' => Contact::factory()->create(['name' => $name])->id,
                'status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour(),
            ]);
        }

        Livewire::actingAs($mine)->test(Index::class)->set('userId', $other->id)->assertSee('Do Outro')->assertSee('Do Meu');
        Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->set('userId', $other->id)->assertSee('Do Outro')->assertDontSee('Do Meu');
    }
}
