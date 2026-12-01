<?php

namespace App\Actions\Inbox;

use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Marca ou desmarca o ticket para a rotina de encerramento automático ignorá-lo. Quem chama autoriza. */
class PauseAutoClose
{
    /** Devolve se mudou: falso com o ticket encerrado ou já no estado pedido. */
    public function __invoke(Ticket $ticket, User $by, bool $paused): bool
    {
        $changed = DB::transaction(function () use ($ticket, $by, $paused): bool {
            $locked = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status === TicketStatus::ENCERRADO || ($locked->auto_close_paused_at !== null) === $paused) {
                return false;
            }

            $locked->forceFill(['auto_close_paused_at' => $paused ? now() : null])->save();
            TicketEvent::create([
                'ticket_id' => $locked->id,
                'type' => $paused ? 'auto_close_paused' : 'auto_close_resumed',
                'actor_user_id' => $by->id,
            ]);

            return true;
        });

        if ($changed) {
            $ticket->refresh();
            TicketUpdated::dispatch($ticket);
        }

        return $changed;
    }
}
