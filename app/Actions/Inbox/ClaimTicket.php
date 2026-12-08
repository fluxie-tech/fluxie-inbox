<?php

namespace App\Actions\Inbox;

use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ClaimTicket
{
    /**
     * Atômico: dois atendentes assumindo ao mesmo tempo, só um vence. É o piso: não assume encerrado nem pendente, mas quem pode assumir é a `TicketPolicy`.
     */
    public function __invoke(Ticket $ticket, User $user): bool
    {
        return DB::transaction(function () use ($ticket, $user): bool {
            $won = Ticket::query()
                ->whereKey($ticket->id)
                ->whereNull('assigned_user_id')
                ->whereNotIn('status', [TicketStatus::ENCERRADO->value, TicketStatus::PENDENTE->value])
                ->update([
                    'assigned_user_id' => $user->id,
                    'status' => TicketStatus::EM_ATENDIMENTO->value,
                    'updated_at' => now(),
                ]) === 1;

            if ($won) {
                TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'claimed', 'actor_user_id' => $user->id]);
            }

            $ticket->refresh();

            if ($won) {
                TicketUpdated::dispatch($ticket);
            }

            return $won;
        });
    }
}
