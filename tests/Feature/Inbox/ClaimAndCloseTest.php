<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\ClaimTicket;
use App\Actions\Inbox\CloseTicket;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaimAndCloseTest extends TestCase
{
    use RefreshDatabase;

    public function test_dois_assumir_em_sequencia_so_o_primeiro_vence(): void
    {
        $ticket = Ticket::factory()->create();
        [$a, $b] = User::factory()->count(2)->create();

        $this->assertTrue((new ClaimTicket)($ticket, $a));
        $this->assertFalse((new ClaimTicket)(Ticket::find($ticket->id), $b));
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
        $this->assertSame($a->id, $ticket->fresh()->assigned_user_id);
        $this->assertSame([$a->id], $ticket->events()->where('type', 'claimed')->pluck('actor_user_id')->all());
    }

    public function test_nao_assume_ticket_encerrado(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::ENCERRADO]);

        $this->assertFalse((new ClaimTicket)($ticket, User::factory()->create()));
    }

    public function test_encerrar_ticket_ja_encerrado_por_outro_devolve_falso_e_atualiza_o_ticket_em_maos(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::EM_ATENDIMENTO]);
        $stale = Ticket::query()->findOrFail($ticket->id);
        $user = User::factory()->create();
        (new CloseTicket)($ticket, $user);
        $this->assertSame(TicketStatus::ENCERRADO, $ticket->status);
        $this->assertNotNull($ticket->closed_at);

        $this->assertFalse((new CloseTicket)($stale, User::factory()->create()));
        $this->assertSame(TicketStatus::ENCERRADO, $stale->status);
        $this->assertSame([$user->id], $ticket->events()->where('type', 'closed')->pluck('actor_user_id')->all());
    }
}
