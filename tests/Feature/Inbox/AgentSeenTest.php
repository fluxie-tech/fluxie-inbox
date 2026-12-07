<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\MessageCreated;
use App\Events\TicketSeen;
use App\Events\TicketUpdated;
use App\Jobs\MarkTicketSeenJob;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\OutgoingMessages;
use App\Support\TicketQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class AgentSeenTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->owner = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->ticket = Ticket::factory()
            ->for(Contact::factory()->create())
            ->for(Channel::factory()->connected()->create())
            ->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->owner->id]);
    }

    private function inbound(string $at = 'now'): Message
    {
        return Message::factory()->for($this->ticket)->create(['direction' => MessageDirection::IN, 'sent_at' => $at === 'now' ? now() : $at]);
    }

    /** A pessoa viu a conversa até esta mensagem do cliente (marca d'água por id, como a ação grava). */
    private function seenUpTo(Message $message): void
    {
        $this->ticket->forceFill(['agent_seen_at' => now()->subMinutes(10), 'agent_seen_message_id' => $message->id])->save();
    }

    private function unread(): int
    {
        return (int) Ticket::query()->tap(TicketQueue::withUnread(...))->findOrFail($this->ticket->id)->getAttribute('unread');
    }

    public function test_o_responsavel_abre_e_a_tela_de_todos_se_atualiza(): void
    {
        Event::fake([TicketSeen::class, TicketUpdated::class]);
        $this->inbound();

        Livewire::actingAs($this->owner)->test(Inbox::class)->call('select', $this->ticket->id);

        $this->assertNotNull($this->ticket->fresh()?->agent_seen_at);
        Event::assertDispatched(TicketSeen::class);
        Event::assertNotDispatched(TicketUpdated::class);
    }

    public function test_supervisor_que_so_espia_nao_dispara_visto(): void
    {
        Event::fake([TicketSeen::class]);
        $this->inbound();

        Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Inbox::class)->call('select', $this->ticket->id);

        Event::assertNotDispatched(TicketSeen::class);
    }

    public function test_responder_pelo_painel_zera_sem_ticket_seen_e_com_message_created(): void
    {
        Event::fake([TicketSeen::class, MessageCreated::class]);
        $this->inbound();

        app(OutgoingMessages::class)->create($this->ticket, $this->owner, 'Oi, já te atendo');

        $this->assertSame(0, $this->unread());
        Event::assertDispatched(MessageCreated::class);
        Event::assertNotDispatched(TicketSeen::class);
    }

    /** O `MessageCreated` redesenha a Fila: o visto já tem de estar no banco quando ele sai. */
    public function test_visto_gravado_antes_do_message_created(): void
    {
        $this->inbound();
        $seen = [];
        Event::listen(MessageCreated::class, function () use (&$seen): void {
            $seen[] = $this->unread();
        });

        app(OutgoingMessages::class)->create($this->ticket, $this->owner, 'Oi, já te atendo');

        $this->assertSame([0], $seen);
    }

    public function test_supervisor_que_so_espia_nao_zera_as_nao_lidas_do_atendente(): void
    {
        $this->inbound();

        Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Inbox::class)->call('select', $this->ticket->id);

        $this->assertNull($this->ticket->fresh()?->agent_seen_at);
        $this->assertSame(1, $this->unread());
    }

    public function test_supervisor_que_espia_nao_manda_visto_ao_cliente(): void
    {
        $this->inbound();

        Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Inbox::class)->call('select', $this->ticket->id);

        Queue::assertNotPushed(MarkTicketSeenJob::class);
    }

    public function test_supervisor_com_a_conversa_aberta_nao_manda_visto_da_mensagem_nova(): void
    {
        $this->inbound();

        Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Transcript::class, ['ticketId' => $this->ticket->id])
            ->dispatch('echo-private:ticket.'.$this->ticket->id.',.message.created', ['ticket_id' => $this->ticket->id, 'direction' => 'in']);

        Queue::assertNotPushed(MarkTicketSeenJob::class);
    }

    /** Leituras de `tickets` por chave que o evento `message.created` provoca com a conversa aberta pelo responsável. */
    private function ticketReadsOnMessageCreated(array $payload): int
    {
        $screen = Livewire::actingAs($this->owner)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
        $reads = 0;
        DB::listen(function ($query) use (&$reads): void {
            $reads += str_contains($query->sql, 'from "tickets"') && str_contains($query->sql, '"tickets"."id" = ?') ? 1 : 0;
        });

        $screen->dispatch('echo-private:ticket.'.$this->ticket->id.',.message.created', ['ticket_id' => $this->ticket->id, ...$payload]);

        return $reads;
    }

    /** O visto ao vivo reaproveita a leitura do ticket que o resto do evento (sync) faz: não soma nenhuma. */
    public function test_mensagem_do_cliente_com_a_conversa_aberta_reaproveita_a_leitura_do_ticket(): void
    {
        $this->inbound();

        $this->assertSame($this->ticketReadsOnMessageCreated([]), $this->ticketReadsOnMessageCreated(['direction' => 'in']));
    }

    public function test_supervisor_que_abre_ticket_sem_dono_manda_visto(): void
    {
        $this->ticket->update(['assigned_user_id' => null, 'status' => TicketStatus::AGUARDANDO]);
        $this->inbound();

        Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Inbox::class)->call('select', $this->ticket->id);

        Queue::assertPushed(MarkTicketSeenJob::class);
    }

    public function test_ticket_sem_responsavel_e_zerado_por_quem_abre(): void
    {
        $this->ticket->update(['assigned_user_id' => null, 'status' => TicketStatus::AGUARDANDO]);
        $this->inbound();

        Livewire::actingAs($this->owner)->test(Inbox::class)->call('select', $this->ticket->id);

        $this->assertNotNull($this->ticket->fresh()?->agent_seen_at);
    }

    public function test_mensagem_nova_com_o_ticket_aberto_na_tela_do_responsavel_zera_de_novo(): void
    {
        $this->seenUpTo($this->inbound(now()->subMinutes(20)->toDateTimeString()));
        $this->inbound();
        $this->assertSame(1, $this->unread());

        Livewire::actingAs($this->owner)->test(Transcript::class, ['ticketId' => $this->ticket->id])
            ->dispatch('echo-private:ticket.'.$this->ticket->id.',.message.created', ['ticket_id' => $this->ticket->id, 'direction' => 'in']);

        $this->assertSame(0, $this->unread());
    }

    /** Aba em segundo plano: a mensagem chega, o cliente recebe o visto, mas para a equipe ela segue não lida até a aba voltar. */
    public function test_aba_em_segundo_plano_nao_zera_o_nao_lido_ate_voltar(): void
    {
        $this->seenUpTo($this->inbound(now()->subMinutes(20)->toDateTimeString()));
        $this->inbound();

        $screen = Livewire::actingAs($this->owner)->test(Transcript::class, ['ticketId' => $this->ticket->id])
            ->set('visible', false)
            ->dispatch('echo-private:ticket.'.$this->ticket->id.',.message.created', ['ticket_id' => $this->ticket->id, 'direction' => 'in']);

        $this->assertSame(1, $this->unread());
        Queue::assertPushed(MarkTicketSeenJob::class);

        $screen->call('seen');

        $this->assertSame(0, $this->unread());
    }

    /** O supervisor espia o ticket e o assume: o `ticket.updated` com a conversa aberta grava o visto (a Fila já zerou o cartão). */
    public function test_assumir_com_a_conversa_aberta_grava_o_visto_no_ticket_updated(): void
    {
        $this->inbound();
        $this->inbound();
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $screen = Livewire::actingAs($supervisor)->test(Transcript::class, ['ticketId' => $this->ticket->id]);

        $this->ticket->update(['assigned_user_id' => $supervisor->id]);
        $screen->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', ['ticket_id' => $this->ticket->id]);

        $this->assertNotNull($this->ticket->fresh()?->agent_seen_message_id);
        $this->assertSame(0, $this->unread());
    }

    public function test_ticket_updated_de_quem_so_espia_nao_grava_o_visto(): void
    {
        $this->inbound();

        Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Transcript::class, ['ticketId' => $this->ticket->id])
            ->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', ['ticket_id' => $this->ticket->id]);

        $this->assertNull($this->ticket->fresh()?->agent_seen_at);
    }

    public function test_ticket_updated_com_a_aba_em_segundo_plano_nao_grava_o_visto(): void
    {
        $this->inbound();

        Livewire::actingAs($this->owner)->test(Transcript::class, ['ticketId' => $this->ticket->id])
            ->set('visible', false)
            ->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', ['ticket_id' => $this->ticket->id]);

        $this->assertNull($this->ticket->fresh()?->agent_seen_at);
    }

    public function test_ticket_updated_de_outro_ticket_ou_sem_ticket_id_nao_grava_o_visto(): void
    {
        $this->inbound();
        $screen = Livewire::actingAs($this->owner)->test(Transcript::class, ['ticketId' => $this->ticket->id]);

        $screen->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', ['ticket_id' => $this->ticket->id + 1]);
        $screen->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', []);

        $this->assertNull($this->ticket->fresh()?->agent_seen_at);
    }

    public function test_voltar_a_aba_nao_zera_o_ticket_de_quem_nao_e_o_responsavel(): void
    {
        $this->inbound();
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);

        Livewire::actingAs($other)->test(Transcript::class, ['ticketId' => $this->ticket->id])->call('seen');

        $this->assertNull($this->ticket->fresh()?->agent_seen_at);
    }

    public function test_a_conversa_traz_o_gatilho_de_visibilidade_da_aba(): void
    {
        Livewire::actingAs($this->owner)->test(Transcript::class, ['ticketId' => $this->ticket->id])
            ->assertSeeHtml('x-data="transcriptVisibility"');
    }

    public function test_responder_pelo_painel_zera(): void
    {
        $this->inbound();

        app(OutgoingMessages::class)->create($this->ticket, $this->owner, 'Oi, já te atendo');

        $this->assertNotNull($this->ticket->fresh()?->agent_seen_at);
        $this->assertSame(0, $this->unread());
    }

    public function test_resposta_do_bot_ou_de_quem_nao_e_o_responsavel_nao_zera(): void
    {
        $this->inbound();

        app(OutgoingMessages::class)->create($this->ticket, null, 'Resposta automática', MessageOrigin::BOT);
        app(OutgoingMessages::class)->create($this->ticket, User::factory()->create(['role' => UserRole::SUPERVISOR]), 'Posso ajudar?');

        $this->assertNull($this->ticket->fresh()?->agent_seen_at);
    }

    public function test_abrir_sem_novidade_nao_dispara_atualizacao(): void
    {
        $this->seenUpTo($this->inbound(now()->subMinutes(5)->toDateTimeString()));
        Event::fake([TicketSeen::class, TicketUpdated::class]);

        Livewire::actingAs($this->owner)->test(Inbox::class)->call('select', $this->ticket->id);

        Event::assertNotDispatched(TicketSeen::class);
        Event::assertNotDispatched(TicketUpdated::class);
    }

    /** O visto grava até onde a pessoa viu (a última mensagem do cliente), não "agora": o que chega depois segue não lido. */
    public function test_visto_grava_a_ultima_mensagem_vista_e_a_que_chega_depois_continua_nao_lida(): void
    {
        $seen = $this->inbound(now()->subMinutes(5)->toDateTimeString());

        Livewire::actingAs($this->owner)->test(Inbox::class)->call('select', $this->ticket->id);

        $this->assertSame($seen->id, $this->ticket->fresh()?->agent_seen_message_id);
        $this->assertNotNull($this->ticket->fresh()?->agent_seen_at);

        $this->inbound(now()->subMinute()->toDateTimeString());
        $this->assertSame(1, $this->unread());
    }

    /** Marca d'água por id: duas mensagens do cliente no MESMO segundo (álbum, rajada) não se confundem, a segunda segue não lida. */
    public function test_mensagem_no_mesmo_segundo_da_ja_vista_continua_nao_lida(): void
    {
        $at = now()->startOfSecond()->subMinutes(5)->toDateTimeString();
        $this->inbound($at);

        Livewire::actingAs($this->owner)->test(Inbox::class)->call('select', $this->ticket->id);
        $this->assertSame(0, $this->unread());

        $this->inbound($at);

        $this->assertSame(1, $this->unread());
    }

    public function test_contador_conta_so_mensagens_do_cliente_depois_de_visto(): void
    {
        $this->assertSame(0, $this->unread(), 'ticket sem mensagens');

        $this->inbound(now()->subMinutes(30)->toDateTimeString());
        $second = $this->inbound(now()->subMinutes(20)->toDateTimeString());
        $this->inbound(now()->subMinutes(2)->toDateTimeString());
        Message::factory()->for($this->ticket)->create(['direction' => MessageDirection::OUT, 'sent_at' => now()->subMinute()]);
        $this->assertSame(3, $this->unread(), 'sem marca de visto conta todas as do cliente');

        $this->seenUpTo($second);
        $this->assertSame(1, $this->unread());
    }
}
