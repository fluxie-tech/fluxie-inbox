<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\MarkTicketSeenByAgent;
use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Events\TicketSeen;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** O visto do atendente: só grava (e avisa a Fila) quando há mensagem do cliente ainda não vista pelo responsável. */
class MarkTicketSeenByAgentTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TicketSeen::class]);
        $this->me = User::factory()->create();
    }

    /** @param  array<string, mixed>  $attributes */
    private function ticket(array $attributes): Ticket
    {
        return Ticket::factory()->create($attributes + ['channel_id' => (Channel::query()->first() ?? Channel::factory()->create())->id]);
    }

    private function inbound(Ticket $ticket): Message
    {
        return Message::factory()->for($ticket)->create(['direction' => MessageDirection::IN]);
    }

    private function mark(Ticket $ticket, bool $announce = true): bool
    {
        return app(MarkTicketSeenByAgent::class)($ticket->fresh() ?? $ticket, $this->me, $announce);
    }

    public function test_quem_nao_e_o_responsavel_e_ticket_encerrado_nao_gravam_visto(): void
    {
        $alheio = $this->ticket(['assigned_user_id' => User::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $encerrado = $this->ticket(['assigned_user_id' => $this->me->id, 'status' => TicketStatus::ENCERRADO]);
        $this->inbound($alheio);
        $this->inbound($encerrado);

        $this->assertFalse($this->mark($alheio));
        $this->assertFalse($this->mark($encerrado));

        $this->assertNull($alheio->fresh()?->agent_seen_at);
        $this->assertNull($encerrado->fresh()?->agent_seen_at);
        Event::assertNotDispatched(TicketSeen::class);
    }

    public function test_primeiro_visto_grava_a_ultima_mensagem_do_cliente_e_avisa_a_fila_uma_vez(): void
    {
        $ticket = $this->ticket(['assigned_user_id' => $this->me->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $this->inbound($ticket);
        $last = $this->inbound($ticket);

        $this->assertTrue($this->mark($ticket));

        $fresh = $ticket->fresh();
        $this->assertNotNull($fresh?->agent_seen_at);
        $this->assertSame($last->id, $fresh->agent_seen_message_id);
        Event::assertDispatchedTimes(TicketSeen::class, 1);
    }

    public function test_sem_mensagem_do_cliente_o_primeiro_visto_grava_sem_marca_e_o_segundo_nao_repete(): void
    {
        $ticket = $this->ticket(['assigned_user_id' => $this->me->id, 'status' => TicketStatus::EM_ATENDIMENTO]);

        $this->assertTrue($this->mark($ticket));
        $this->assertNull($ticket->fresh()?->agent_seen_message_id);
        $this->assertNotNull($ticket->fresh()?->agent_seen_at);
        $this->assertFalse($this->mark($ticket));
    }

    public function test_sem_mensagem_nova_nao_repete_e_com_mensagem_nova_grava_de_novo(): void
    {
        $ticket = $this->ticket(['assigned_user_id' => $this->me->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $first = $this->inbound($ticket);
        $this->assertTrue($this->mark($ticket));

        $this->assertFalse($this->mark($ticket));
        Event::assertDispatchedTimes(TicketSeen::class, 1);

        $second = $this->inbound($ticket);

        $this->assertTrue($this->mark($ticket));
        $this->assertGreaterThan($first->id, $ticket->fresh()?->agent_seen_message_id);
        $this->assertSame($second->id, $ticket->fresh()?->agent_seen_message_id);
    }

    public function test_visto_antigo_sem_marca_de_mensagem_grava_a_marca_quando_ha_mensagem_do_cliente(): void
    {
        $ticket = $this->ticket(['assigned_user_id' => $this->me->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'agent_seen_at' => now()->subHour(), 'agent_seen_message_id' => null]);
        $message = $this->inbound($ticket);

        $this->assertTrue($this->mark($ticket));
        $this->assertSame($message->id, $ticket->fresh()?->agent_seen_message_id);
    }

    public function test_sem_anunciar_nao_avisa_a_fila(): void
    {
        $ticket = $this->ticket(['assigned_user_id' => $this->me->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $this->inbound($ticket);

        $this->assertTrue($this->mark($ticket, false));

        Event::assertNotDispatched(TicketSeen::class);
    }
}
