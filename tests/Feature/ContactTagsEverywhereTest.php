<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Contacts\Index as ContactsIndex;
use App\Livewire\History\Index as HistoryIndex;
use App\Livewire\Inbox\NewConversation;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A etiqueta do contato aparece nas listas além da Fila: Contatos (com filtro), Histórico (lista e painel) e Nova conversa. */
class ContactTagsEverywhereTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::ADMIN]);
    }

    public function test_contatos_filtra_pela_etiqueta_do_contato_e_mostra_os_chips_na_linha(): void
    {
        $tag = Tag::factory()->contato()->create(['name' => 'Revenda']);
        Tag::factory()->create(['name' => 'Só da conversa']);
        Contact::factory()->create(['name' => 'Com Etiqueta'])->tags()->attach($tag);
        Contact::factory()->create(['name' => 'Sem Etiqueta']);

        $page = Livewire::actingAs($this->admin)->test(ContactsIndex::class)
            ->assertSee('Com Etiqueta')->assertSee('Sem Etiqueta')->assertSee('Revenda')
            ->assertDontSee('Só da conversa');

        $page->set('tagId', $tag->id)->assertSee('Com Etiqueta')->assertDontSee('Sem Etiqueta');
    }

    public function test_historico_mostra_a_etiqueta_do_contato_na_lista_e_no_painel(): void
    {
        $contact = Contact::factory()->create(['name' => 'Cliente Antigo']);
        $contact->tags()->attach(Tag::factory()->contato()->create(['name' => 'Inadimplente']));
        $ticket = Ticket::factory()->create([
            'contact_id' => $contact->id,
            'channel_id' => Channel::factory()->create()->id,
            'status' => TicketStatus::ENCERRADO,
            'closed_at' => now()->subHour(),
        ]);

        $screen = Livewire::actingAs($this->admin)->test(HistoryIndex::class)->assertSee('Inadimplente');
        $naLista = substr_count($screen->html(), 'Inadimplente');

        $screen->call('select', $ticket->id);

        $this->assertGreaterThan($naLista, substr_count($screen->html(), 'Inadimplente'), 'o painel também mostra a etiqueta do contato');
    }

    public function test_nova_conversa_mostra_a_etiqueta_do_contato_nos_resultados(): void
    {
        Contact::factory()->create(['name' => 'Maria Souza'])->tags()->attach(Tag::factory()->contato()->create(['name' => 'VIP']));

        Livewire::actingAs($this->admin)->test(NewConversation::class)
            ->set('search', 'Maria')
            ->assertSee('VIP');
    }

    public function test_nova_conversa_aberta_rele_a_etiqueta_renomeada_com_o_evento(): void
    {
        $tag = Tag::factory()->contato()->create(['name' => 'Antiga']);
        Contact::factory()->create(['name' => 'Maria Souza'])->tags()->attach($tag);
        $modal = Livewire::actingAs($this->admin)->test(NewConversation::class)->set('search', 'Maria')->assertSee('Antiga');
        $tag->update(['name' => 'Renomeada']);

        $modal->dispatch('echo-private:inbox,.tags.changed')->assertSee('Renomeada')->assertDontSee('Antiga');
    }
}
