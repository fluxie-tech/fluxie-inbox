<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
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
        return Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Queue::class);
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
    public function test_o_botao_do_filtro_so_aparece_com_etiquetas_cadastradas(bool $contato, bool $conversa, bool $aparece): void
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
}
