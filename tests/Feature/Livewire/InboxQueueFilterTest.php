<?php

namespace Tests\Feature\Livewire;

use App\Enums\QueueDensity;
use App\Enums\QueueSort;
use App\Enums\TicketStatus;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InboxQueueFilterTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(string $name): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => Channel::query()->firstOrCreate(['waha_session' => 'main'], ['name' => 'WhatsApp'])->id,
            'contact_id' => Contact::factory()->create(['name' => $name])->id,
            'status' => TicketStatus::AGUARDANDO,
        ]);
    }

    private function page(): Testable
    {
        return Livewire::actingAs(User::factory()->admin()->create())->test(Queue::class);
    }

    public function test_filtro_por_etiqueta_do_contato_casa_pelo_contato_do_ticket(): void
    {
        $tag = Tag::factory()->contato()->create();
        $this->ticket('Com Etiqueta')->contact->tags()->attach($tag);
        $this->ticket('Sem Etiqueta');

        $this->page()->set('tagId', $tag->id)->assertSee('Com Etiqueta')->assertDontSee('Sem Etiqueta');
    }

    public function test_filtro_por_etiqueta_da_conversa_casa_pelo_ticket(): void
    {
        $tag = Tag::factory()->create();
        $this->ticket('Com Etiqueta')->tags()->attach($tag);
        $this->ticket('Sem Etiqueta');

        $this->page()->set('tagId', $tag->id)->assertSee('Com Etiqueta')->assertDontSee('Sem Etiqueta');
    }

    /** @return array<string, array{0: bool, 1: bool, 2: bool}> */
    public static function etiquetasCadastradas(): array
    {
        return [
            'nenhuma' => [false, false, false],
            'só do contato' => [true, false, true],
            'só da conversa' => [false, true, true],
        ];
    }

    #[DataProvider('etiquetasCadastradas')]
    public function test_o_seletor_de_etiqueta_so_aparece_com_etiquetas_cadastradas(bool $contato, bool $conversa, bool $aparece): void
    {
        $contato && Tag::factory()->contato()->create();
        $conversa && Tag::factory()->create();

        $aparece ? $this->page()->assertSee('Filtrar por etiqueta') : $this->page()->assertDontSee('Filtrar por etiqueta');
    }

    public function test_com_etiqueta_ativa_o_chip_mostra_o_nome_e_limpar_devolve_a_lista(): void
    {
        $tag = Tag::factory()->create(['name' => 'Orçamento']);
        $this->ticket('Com Etiqueta')->tags()->attach($tag);
        $this->ticket('Sem Etiqueta');

        $page = $this->page()->assertDontSee('Remover filtro: Orçamento');

        $page->set('tagId', $tag->id)->assertSee('Remover filtro: Orçamento')->assertDontSee('Sem Etiqueta');

        $page->set('tagId', null)->assertDontSee('Remover filtro: Orçamento')->assertSee('Sem Etiqueta');
    }

    public function test_o_seletor_agrupa_as_etiquetas_por_escopo(): void
    {
        Tag::factory()->contato()->create(['name' => 'Revenda']);
        Tag::factory()->create(['name' => 'Orçamento']);

        // O seletor leva as etiquetas em `data-tags` (JSON), cada uma com o grupo; as do contato vêm antes das da conversa.
        $this->page()->assertSeeInOrder(['Revenda', 'Do contato', 'Orçamento', 'Da conversa']);
    }

    public function test_filtros_ligados_aparecem_no_botao_e_fora_dele_e_limpar_nao_mexe_em_busca_ordem_nem_densidade(): void
    {
        $tag = Tag::factory()->create(['name' => 'Orçamento']);
        $this->ticket('Na Triagem')->forceFill(['status' => TicketStatus::PENDENTE])->save();
        $user = User::factory()->admin()->create(['queue_sort' => QueueSort::RECENTE, 'queue_density' => QueueDensity::COMPACTO]);

        $page = Livewire::actingAs($user)->test(Queue::class);
        // Ordem e densidade fora do padrão não são filtro.
        $page->assertDontSee('queue-active-filters')->assertDontSeeText('ativo');

        $page->set('search', 'Triagem')->set('tagId', $tag->id)->assertSeeText('1 ativo')
            ->set('bot', true)->assertSeeText('2 ativos')
            ->assertSee('Remover filtro: Orçamento')->assertSee('Remover filtro: Na automação');

        $page->call('removeFilters')->assertSet('tagId', null)->assertSet('bot', false)->assertSet('search', 'Triagem')
            ->assertDontSee('queue-active-filters');
        $this->assertSame([QueueSort::RECENTE, QueueDensity::COMPACTO], [$user->fresh()->queue_sort, $user->fresh()->queue_density]);
    }

    /** Em Encerradas a etiqueta não filtra: dizer que está ativa enganaria; ao voltar, ela vale de novo. */
    public function test_em_encerradas_a_etiqueta_nao_conta_como_filtro_ativo(): void
    {
        $tag = Tag::factory()->create(['name' => 'Orçamento']);

        $this->page()->set('tagId', $tag->id)->set('tab', 'encerrados')->assertDontSee('queue-active-filters')->assertDontSee('Filtrar por etiqueta')
            ->set('tab', 'todos')->assertSee('Remover filtro: Orçamento');
    }

    public function test_na_automacao_a_ordem_fica_desabilitada_com_o_motivo_escrito(): void
    {
        $this->ticket('Na Triagem')->forceFill(['status' => TicketStatus::PENDENTE])->save();

        $this->page()->assertDontSee('Na automação fica do mais recente')->set('bot', true)->assertSee('Na automação fica do mais recente');
    }
}
