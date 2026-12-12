<?php

namespace Tests\Feature\History;

use App\Actions\Inbox\ReopenTicket;
use App\Enums\ClosedReason;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\History\Index;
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

/** O Histórico relê o banco quando o websocket avisa, sem mexer nos filtros da URL. */
class HistoryLiveTest extends TestCase
{
    use RefreshDatabase;

    private ?Channel $channel = null;

    private function closed(Contact $contact, int $minutesAgo = 0): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => ($this->channel ??= Channel::factory()->create())->id,
            'contact_id' => $contact->id,
            'status' => TicketStatus::ENCERRADO,
            'closed_at' => now()->subMinutes($minutesAgo),
        ]);
    }

    public function test_ticket_encerrado_depois_de_montar_aparece_e_os_filtros_ficam(): void
    {
        $page = Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))
            ->test(Index::class)
            ->set('q', 'Maria')
            ->set('outcome', 'resolvido');

        $ticket = $this->closed(Contact::factory()->create(['name' => 'Maria Silva']));

        $page->assertDontSee('Maria Silva')
            ->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $ticket->id])
            ->assertSet('q', 'Maria')
            ->assertSet('outcome', 'resolvido');

        $page->set('outcome', '')->assertSee('Maria Silva');
    }

    public function test_ticket_encerrado_depois_de_montar_aparece_com_o_evento(): void
    {
        $page = Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Index::class);
        $ticket = $this->closed(Contact::factory()->create(['name' => 'Joana Lima']));

        $page->assertDontSee('Joana Lima')
            ->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $ticket->id])
            ->assertSee('Joana Lima');
    }

    private function page(): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Index::class);
    }

    public function test_ticket_aberto_nao_redesenha_o_historico(): void
    {
        $page = $this->page();
        $open = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO]);

        $result = $page->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $open->id]);

        $this->assertArrayNotHasKey('html', $result->effects);
    }

    public function test_ticket_encerrado_fora_do_filtro_nao_redesenha(): void
    {
        $page = $this->page()->set('q', 'Maria');
        $other = $this->closed(Contact::factory()->create(['name' => 'Joao Souza']));

        $this->assertArrayNotHasKey('html', $page->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $other->id])->effects);

        $mine = $this->closed(Contact::factory()->create(['name' => 'Maria Costa']));
        $page->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $mine->id])->assertSee('Maria Costa');
    }

    public function test_ticket_aberto_na_conversa_mostrada_redesenha(): void
    {
        $ticket = $this->closed(Contact::factory()->create());
        $page = $this->page()->call('select', $ticket->id);

        $result = $page->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $ticket->id]);

        $this->assertArrayHasKey('html', $result->effects);
    }

    /** @return array<string, array{bool}> */
    public static function painelAberto(): array
    {
        return ['com o painel aberto no ticket' => [true], 'sem painel aberto' => [false]];
    }

    #[DataProvider('painelAberto')]
    public function test_ticket_reaberto_sai_da_lista_e_volta_ao_encerrar_de_novo(bool $selected): void
    {
        $atendente = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $ticket = $this->closed(Contact::factory()->create(['name' => 'Rita Prado']));
        $ticket->forceFill(['closed_reason' => ClosedReason::MANUAL])->save();
        $page = Livewire::actingAs($atendente)->test(Index::class)->assertSee('Rita Prado');

        if ($selected) {
            $page->call('select', $ticket->id);
        }

        $this->assertTrue((new ReopenTicket)($ticket, $atendente));
        $page->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $ticket->id])
            ->assertDontSee('Rita Prado');

        $ticket->refresh()->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now(), 'closed_reason' => ClosedReason::MANUAL])->save();
        $page->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $ticket->id])
            ->assertSee('Rita Prado');
    }

    public function test_ticket_id_invalido_nao_redesenha(): void
    {
        $result = $this->page()->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 'abc']);

        $result->assertHasNoErrors();
        $this->assertArrayNotHasKey('html', $result->effects);
    }

    public function test_etiqueta_renomeada_aparece_nos_chips_com_o_evento(): void
    {
        $contact = Contact::factory()->create();
        $tag = Tag::factory()->contato()->create(['name' => 'Antiga']);
        $contact->tags()->attach($tag);
        $this->closed($contact);
        $page = $this->page()->assertSee('Antiga');
        $tag->update(['name' => 'Renomeada']);

        $result = $page->dispatch('echo-private:inbox,.tags.changed')->assertSee('Renomeada')->assertDontSee('Antiga');
        $this->assertArrayHasKey('html', $result->effects);
    }

    public function test_contato_renomeado_aparece_com_o_nome_novo(): void
    {
        $contact = Contact::factory()->create(['name' => 'Nome Antigo']);
        $this->closed($contact);
        $page = Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Index::class);

        $contact->update(['name' => 'Nome Novo']);

        $page->assertSee('Nome Antigo')
            ->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $contact->id])
            ->assertSee('Nome Novo')
            ->assertDontSee('Nome Antigo');
    }

    public function test_contact_updated_de_contato_sem_ticket_encerrado_nao_redesenha(): void
    {
        $page = $this->page();
        $semEncerrado = Contact::factory()->create();

        $this->assertArrayNotHasKey('html', $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $semEncerrado->id])->effects);
        $this->assertArrayNotHasKey('html', $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => 'abc'])->effects);
    }

    public function test_contact_updated_de_contato_com_encerrado_redesenha(): void
    {
        $contact = Contact::factory()->create();
        $this->closed($contact);
        $page = $this->page();

        $this->assertArrayHasKey('html', $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $contact->id])->effects);
    }

    public function test_contact_updated_do_ticket_aberto_e_do_contato_filtrado_redesenha(): void
    {
        $ticket = $this->closed(Contact::factory()->create());
        $aberto = $this->page()->call('select', $ticket->id)->set('q', 'zzz-sem-resultado');
        $this->assertArrayHasKey('html', $aberto->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $ticket->contact_id])->effects);

        $filtrado = Contact::factory()->create();
        $page = Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Index::class, ['contactId' => $filtrado->id]);
        $this->assertArrayHasKey('html', $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $filtrado->id])->effects);
    }

    public function test_contact_updated_com_ticket_da_url_que_o_usuario_nao_le_nao_redesenha(): void
    {
        $foreign = $this->closed(Contact::factory()->create());
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $page = Livewire::actingAs($agent)->withQueryParams(['ticketId' => $foreign->id])->test(Index::class);

        $this->assertArrayNotHasKey('html', $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $foreign->contact_id])->effects);
    }

    public function test_contato_renomeado_para_fora_da_busca_some_da_lista(): void
    {
        $contact = Contact::factory()->create(['name' => 'Maria Velha']);
        $this->closed($contact);
        $page = $this->page()->set('q', 'Maria')->assertSee('Maria Velha');

        $contact->update(['name' => 'Joana Nova']);
        $result = $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $contact->id]);

        $this->assertArrayHasKey('html', $result->effects);
        $result->assertDontSee('Maria Velha');
    }

    public function test_pagina_2_segue_a_mesma_depois_do_evento(): void
    {
        $tickets = collect(range(1, 26))->map(fn (int $i): Ticket => $this->closed(Contact::factory()->create(['name' => sprintf('Cliente %02d', $i)]), $i));
        $page = Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Index::class)
            ->call('gotoPage', 2)
            ->assertSee('Cliente 26')->assertDontSee('Cliente 01');

        $page->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $tickets->first()->id])
            ->assertSet('paginators.page', 2)
            ->assertSee('Cliente 26')
            ->assertDontSee('Cliente 01');
    }

    public function test_reconexao_tambem_relê(): void
    {
        $page = Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Index::class);
        $this->closed(Contact::factory()->create(['name' => 'Rita Souza']));

        $page->assertDontSee('Rita Souza')->dispatch('realtime-reconnected')->assertSee('Rita Souza');
    }
}
