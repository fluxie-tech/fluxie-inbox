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
        $page->assertDontSee('Limpar filtros')->set('sectorId', Sector::factory()->create()->id)->assertSee('Limpar filtros');
    }

    /** "Mais filtros" conta só o que fica dentro dele: a busca e o preset do período não entram, e as datas do Personalizado contam uma vez. */
    public function test_cada_campo_fora_do_padrao_conta_um(): void
    {
        $page = $this->page()->set('q', 'maria');
        $steps = [
            ['period', '7', 1, 0],
            ['period', 'custom', 1, 1],
            ['to', '2026-11-30', 2, 1],
            ['sectorId', Sector::factory()->create()->id, 3, 2],
            ['outcome', (string) CloseReason::query()->value('id'), 4, 3],
            ['userId', User::factory()->create()->id, 5, 4],
        ];

        foreach ($steps as [$field, $value, $active, $more]) {
            $page->set($field, $value);
            $this->assertSame([$active, $more], [$page->viewData('activeFilters'), $page->viewData('moreFilters')], "{$field} = {$value}");
        }

        $page->call('gotoPage', 2)->call('clearFilters')
            ->assertSet('from', $this->defaultFrom())->assertSet('to', '')->assertSet('sectorId', null)->assertSet('outcome', '')->assertSet('userId', null)
            ->assertSet('period', '30')->assertSet('q', 'maria')->assertSet('paginators.page', 1);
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
            'link cortado' => ['2026-12-'],
            'dia que não existe' => ['2026-02-30'],
            'ano que o banco recusa' => ['0000-01-01'],
        ];
    }

    /** Cada preset filtra a lista e limpa o Até; "Personalizado" com datas dá o mesmo resultado do De/Até de antes. */
    public function test_o_periodo_filtra_a_lista(): void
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

        $page = $this->page()->set('period', 'custom')->set('from', now()->subDays(25)->toDateString())->set('to', now()->subDays(2)->toDateString());
        $page->assertSee(['Tres Dias', 'Vinte Dias'])->assertDontSee(['Bia Agora', 'Quarenta Dias']);

        $page->set('period', 'hoje')->assertSee('Bia Agora')->assertDontSee(['Tres Dias', 'Vinte Dias', 'Quarenta Dias']);
        $page->set('period', '7')->assertSee(['Bia Agora', 'Tres Dias'])->assertDontSee(['Vinte Dias', 'Quarenta Dias']);
        $page->set('period', '30')->assertSee(['Bia Agora', 'Tres Dias', 'Vinte Dias'])->assertDontSee('Quarenta Dias');
    }

    /** Vindo de "Ver todos" de um contato não há janela padrão: `De` vazio é o padrão e qualquer data conta. */
    public function test_com_contato_o_padrao_de_de_e_vazio(): void
    {
        $contact = Contact::factory()->create();
        $page = $this->page(params: ['contactId' => $contact->id]);

        $this->assertSame('', $page->get('from'));
        $this->assertSame(0, $page->viewData('activeFilters'));
        $this->assertSame(1, $page->set('from', '2026-01-01')->viewData('activeFilters'));
        $page->call('clearFilters')->assertSet('contactId', $contact->id)->assertSet('from', '');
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
