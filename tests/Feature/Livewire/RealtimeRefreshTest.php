<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Alerts\Bell;
use App\Livewire\Contacts\ContactCard;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue;
use App\Livewire\Inbox\Transcript;
use App\Livewire\Settings\ChannelCard;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\ChannelUp;
use App\Services\Inbox\TranscriptQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MountsTranscriptPage;
use Tests\TestCase;

/**
 * O Reverb não reenvia o que se perdeu: depois de uma queda do websocket (notebook que dormiu, rede, deploy) as telas
 * pedem nova leitura do banco (`realtime-reconnected`), e o estado do canal chega por evento, não só pelo polling.
 */
class RealtimeRefreshTest extends TestCase
{
    use MountsTranscriptPage;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::ADMIN]);
    }

    private function ticket(): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create(['name' => 'Cliente Realtime'])->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->admin->id,
        ]);
    }

    public function test_cartao_de_canal_acompanha_o_evento_de_estado_sem_esperar_o_polling(): void
    {
        $channel = Channel::factory()->create(['status' => ChannelStatus::STOPPED]);

        $screen = Livewire::actingAs($this->admin)->test(ChannelCard::class, ['channel' => $channel])
            ->assertSee(ChannelStatus::STOPPED->label());

        $channel->update(['status' => ChannelStatus::WORKING]);

        $screen->dispatch('echo-private:inbox,.channel.status', ['channel_id' => $channel->id, 'status' => 'WORKING'])
            ->assertSee(ChannelStatus::WORKING->label());
    }

    public function test_cartao_de_canal_ignora_o_estado_de_outro_canal(): void
    {
        $mine = Channel::factory()->create(['status' => ChannelStatus::STOPPED, 'waha_session' => 'a']);
        $other = Channel::factory()->create(['status' => ChannelStatus::STOPPED, 'waha_session' => 'b']);

        $screen = Livewire::actingAs($this->admin)->test(ChannelCard::class, ['channel' => $mine]);

        $mine->update(['status' => ChannelStatus::WORKING]);

        $screen->dispatch('echo-private:inbox,.channel.status', ['channel_id' => $other->id, 'status' => 'WORKING'])
            ->assertSee(ChannelStatus::STOPPED->label())
            ->assertDontSee(ChannelStatus::WORKING->label());
    }

    public function test_conversa_se_atualiza_quando_o_websocket_volta(): void
    {
        $ticket = $this->ticket();
        $screen = Livewire::actingAs($this->admin)->test(Transcript::class, ['ticketId' => $ticket->id]);
        $pagina = $this->transcriptPage($this->admin, $ticket)->assertDontSee('mensagem que chegou na queda');

        Message::factory()->for($ticket)->create(['body' => 'mensagem que chegou na queda']);

        // O casco avisa a página viva; é ela que relê as mensagens.
        $screen->dispatch('realtime-reconnected')->assertDispatched('transcript-page.'.$ticket->id.'.'.$screen->get('pages')[0]['id']);
        $pagina->dispatch('transcript-page.'.$ticket->id.'.1')->assertSee('mensagem que chegou na queda');
    }

    public function test_reconectar_avisa_todas_as_paginas(): void
    {
        $ticket = $this->ticket();
        Message::factory()->for($ticket)->count(TranscriptQuery::LIVE + 5)->create();
        $screen = Livewire::actingAs($this->admin)->test(Transcript::class, ['ticketId' => $ticket->id]);

        $screen->dispatch('realtime-reconnected');

        $this->assertEqualsCanonicalizing(
            array_map(fn (array $page): string => 'transcript-page.'.$ticket->id.'.'.$page['id'], $screen->get('pages')),
            array_column($screen->effects['dispatches'] ?? [], 'name'),
        );
        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    public function test_fila_se_atualiza_quando_o_websocket_volta(): void
    {
        $screen = Livewire::actingAs($this->admin)->test(Queue::class)->assertDontSee('Cliente Realtime');

        $this->ticket();

        $screen->dispatch('realtime-reconnected')->assertSee('Cliente Realtime');
    }

    public function test_fila_acompanha_o_estado_do_canal_do_ticket_aberto(): void
    {
        $ticket = $this->ticket();
        $ticket->channel->update(['name' => 'Canal Antigo']);

        $screen = Livewire::actingAs($this->admin)->test(Inbox::class)->call('select', $ticket->id)->assertSee('Canal Antigo');

        $ticket->channel->update(['name' => 'Canal Renomeado', 'status' => ChannelStatus::STOPPED]);

        $screen->dispatch('echo-private:inbox,.channel.status', ['channel_id' => $ticket->channel_id, 'status' => 'STOPPED'])
            ->assertSee('Canal Renomeado');
    }

    public function test_fila_acompanha_o_estado_do_canal_do_card(): void
    {
        $ticket = $this->ticket();
        $ticket->channel->update(['name' => 'Canal Antigo']);
        Channel::factory()->create(['waha_session' => 'segundo']); // com dois canais ativos o card mostra o nome do canal

        $screen = Livewire::actingAs($this->admin)->test(Queue::class, ['openTicketId' => $ticket->id])->assertSee('Canal Antigo');

        $ticket->channel->update(['name' => 'Canal Renomeado', 'status' => ChannelStatus::STOPPED]);

        $screen->dispatch('echo-private:inbox,.channel.status', ['channel_id' => $ticket->channel_id, 'status' => 'STOPPED'])
            ->assertSee('Canal Renomeado');
    }

    public function test_ficha_de_contato_do_inbox_se_atualiza_quando_o_websocket_volta(): void
    {
        $ticket = $this->ticket();

        $screen = Livewire::actingAs($this->admin)->test(ContactCard::class, ['contactId' => $ticket->contact_id, 'compact' => true, 'currentTicketId' => $ticket->id]);

        $earlier = Ticket::factory()->create(['channel_id' => $ticket->channel_id, 'contact_id' => $ticket->contact_id, 'status' => TicketStatus::ENCERRADO, 'protocol' => '2026-000777']);

        $screen->dispatch('realtime-reconnected')->assertSee($earlier->protocol);
    }

    public function test_sino_mostra_o_horario_pronto_do_servidor(): void
    {
        $this->admin->notify(new ChannelUp(Channel::factory()->create(['name' => 'Canal do sino'])));

        $html = Livewire::actingAs($this->admin)->test(Bell::class)->assertSee('Canal do sino')->html();

        // O texto "há 3 segundos" vem pronto do servidor e só muda quando o sino redesenha: a cada alerta e ao navegar (aceito na 1ª spec).
        $this->assertDoesNotMatchRegularExpression('/x-data="relativeTime\(/', $html);
        $this->assertMatchesRegularExpression('/<time datetime="\d{4}-\d{2}-\d{2}T[^"]*"[^>]*>\s*\S[^<]*<\/time>/u', $html);
    }
}
