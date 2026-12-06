<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Contacts\ContactCard;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Nome editado do contato chega à Fila, ao cabeçalho e à ficha sem clicar em outro cliente. */
class ContactLiveTest extends TestCase
{
    use RefreshDatabase;

    private const ECHO = 'echo-private:inbox,.contact.updated';

    private Contact $contact;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['role' => UserRole::ADMIN]);
        $this->contact = Contact::factory()->create(['name' => 'Antigo']);
    }

    private function ticket(): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => $this->contact->id,
            'status' => TicketStatus::AGUARDANDO,
        ]);
    }

    private function inbox(?Ticket $ticket = null): Testable
    {
        return Livewire::actingAs($this->user)->test(Inbox::class)->call('select', ($ticket ?? $this->ticket())->id)->assertSee('Antigo');
    }

    /** A Fila com o ticket aberto na conversa (o `Inbox` o passa pelo `openTicketId`). */
    private function queue(?Ticket $ticket = null): Testable
    {
        return Livewire::actingAs($this->user)->test(Queue::class, ['openTicketId' => ($ticket ?? $this->ticket())->id])->assertSee('Antigo');
    }

    public function test_fila_troca_o_nome_quando_a_ficha_salva(): void
    {
        $ticket = $this->ticket();
        $inbox = $this->inbox($ticket);
        $queue = $this->queue($ticket);
        $this->contact->update(['name' => 'Novo']);

        $inbox->dispatch('contact-saved', contactId: $this->contact->id)->assertSee('Novo')->assertDontSee('Antigo');
        $queue->dispatch('contact-saved', contactId: $this->contact->id)->assertSee('Novo')->assertDontSee('Antigo');
    }

    public function test_fila_rele_a_etiqueta_renomeada_pelo_websocket(): void
    {
        $tag = Tag::factory()->contato()->create(['name' => 'Antiga']);
        $this->contact->tags()->attach($tag);
        $inbox = $this->queue()->assertSee('Antiga');
        $tag->update(['name' => 'Renomeada']);

        $inbox->dispatch('echo-private:inbox,.tags.changed')->assertSee('Renomeada')->assertDontSee('Antiga');
        $this->assertArrayHasKey('html', $inbox->effects);
    }

    public function test_filtro_de_etiqueta_apagada_some_com_o_evento(): void
    {
        $tag = Tag::factory()->contato()->create();
        $this->contact->tags()->attach($tag);
        $inbox = $this->queue()->set('tagId', $tag->id);
        $tag->delete();

        $inbox->dispatch('echo-private:inbox,.tags.changed')->assertSet('tagId', null)->assertSee('Antigo');
    }

    public function test_url_com_etiqueta_apagada_abre_sem_filtro(): void
    {
        $tag = Tag::factory()->contato()->create();
        $id = $tag->id;
        $tag->delete();
        Ticket::factory()->create(['channel_id' => Channel::factory()->connected()->create()->id, 'contact_id' => $this->contact->id, 'status' => TicketStatus::AGUARDANDO]);

        Livewire::withQueryParams(['tagId' => $id])->actingAs($this->user)->test(Queue::class)->assertSet('tagId', null)->assertSee('Antigo');
    }

    public function test_fila_troca_o_nome_pelo_websocket(): void
    {
        $ticket = $this->ticket();
        $inbox = $this->inbox($ticket);
        $queue = $this->queue($ticket);
        $this->contact->update(['name' => 'Novo']);

        $inbox->dispatch(self::ECHO, ['contact_id' => $this->contact->id])->assertSee('Novo')->assertDontSee('Antigo');
        $queue->dispatch(self::ECHO, ['contact_id' => $this->contact->id])->assertSee('Novo')->assertDontSee('Antigo');
    }

    public function test_fila_redesenha_contato_renomeado_para_fora_da_busca_e_tira_o_cartao_velho(): void
    {
        Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => $this->contact->id,
            'status' => TicketStatus::AGUARDANDO,
        ]);
        // A busca "ntig" não repete o nome inteiro no campo: o `assertDontSee` olha só o cartão.
        $inbox = Livewire::actingAs($this->user)->test(Queue::class)->set('search', 'ntig')->assertSee('Antigo');
        $this->contact->update(['name' => 'Novo']);

        $result = $inbox->dispatch(self::ECHO, ['contact_id' => $this->contact->id]);

        $this->assertArrayHasKey('html', $result->effects);
        $result->assertDontSee('Antigo');
    }

    public function test_fila_ignora_contact_updated_de_contato_sem_ticket_visivel(): void
    {
        $inbox = $this->queue();
        $outro = Contact::factory()->create();

        $this->assertArrayNotHasKey('html', $inbox->dispatch(self::ECHO, ['contact_id' => $outro->id])->effects);
        $this->assertArrayNotHasKey('html', $inbox->dispatch(self::ECHO, ['contact_id' => 'abc'])->effects);
    }

    public function test_fila_redesenha_com_contact_updated_de_contato_com_ticket_visivel_inclusive_id_como_texto(): void
    {
        $inbox = $this->queue();

        $this->assertArrayHasKey('html', $inbox->dispatch(self::ECHO, ['contact_id' => $this->contact->id])->effects);
        $this->assertArrayHasKey('html', $inbox->dispatch(self::ECHO, ['contact_id' => (string) $this->contact->id])->effects);
    }

    /** Atendente de um setor com um ticket encerrado dele: `visibleTo` não o cobre, só o histórico. */
    private function atendenteComEncerrado(int $closedDaysAgo): array
    {
        $sector = Sector::factory()->create();
        $user = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $user->sectors()->attach($sector);
        $ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => $this->contact->id,
            'sector_id' => $sector->id,
            'status' => TicketStatus::ENCERRADO,
            'closed_at' => now()->subDays($closedDaysAgo),
        ]);

        return [$user, $ticket];
    }

    public function test_fila_redesenha_com_contact_updated_de_encerrado_da_aba(): void
    {
        [$user] = $this->atendenteComEncerrado(1);
        $inbox = Livewire::actingAs($user)->test(Queue::class);

        $this->assertArrayHasKey('html', $inbox->dispatch(self::ECHO, ['contact_id' => $this->contact->id])->effects);
    }

    public function test_fila_redesenha_com_contact_updated_do_ticket_encerrado_aberto_na_tela(): void
    {
        [$user, $ticket] = $this->atendenteComEncerrado(30);
        $inbox = Livewire::actingAs($user)->test(Queue::class, ['openTicketId' => $ticket->id]);

        $this->assertArrayHasKey('html', $inbox->dispatch(self::ECHO, ['contact_id' => $this->contact->id])->effects);
    }

    public function test_fila_ignora_contact_updated_de_ticket_de_setor_que_o_usuario_nao_ve(): void
    {
        $inbox = Livewire::actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))->test(Queue::class);
        Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => $this->contact->id,
            'sector_id' => Sector::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
        ]);

        $this->assertArrayNotHasKey('html', $inbox->dispatch(self::ECHO, ['contact_id' => $this->contact->id])->effects);
    }

    public function test_ficha_fechada_rele_o_contato(): void
    {
        $card = Livewire::actingAs($this->user)->test(ContactCard::class, ['contactId' => $this->contact->id]);
        $this->contact->update(['name' => 'Novo']);

        $card->dispatch(self::ECHO, ['contact_id' => $this->contact->id])->assertSee('Novo')->assertSet('form.name', 'Novo');
    }

    public function test_ficha_em_edicao_nao_e_sobrescrita(): void
    {
        $card = Livewire::actingAs($this->user)->test(ContactCard::class, ['contactId' => $this->contact->id])
            ->call('toggleEdit')->set('form.name', 'Digitando');
        $this->contact->update(['name' => 'Novo']);

        $card->dispatch(self::ECHO, ['contact_id' => $this->contact->id])->assertSet('form.name', 'Digitando');
    }

    public function test_evento_de_outro_contato_nao_renderiza(): void
    {
        $card = Livewire::actingAs($this->user)->test(ContactCard::class, ['contactId' => $this->contact->id]);
        $outro = Contact::factory()->create(['name' => 'Outro']);
        $this->contact->update(['name' => 'Novo']);

        $card->dispatch(self::ECHO, ['contact_id' => $outro->id])->assertSet('form.name', 'Antigo')->assertDontSee('Novo');
        $this->assertArrayNotHasKey('html', $card->effects);
    }
}
