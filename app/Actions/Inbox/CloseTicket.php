<?php

namespace App\Actions\Inbox;

use App\Enums\ClosedReason;
use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\BotSession;
use App\Models\CloseReason;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Support\TicketUndoSnapshot;
use Illuminate\Support\Facades\DB;

use function array_filter;

class CloseTicket
{
    /**
     * Idempotente: só o fechamento que de fato mudou o status grava evento. Devolve falso quando o ticket já estava encerrado.
     */
    public function __invoke(Ticket $ticket, ?User $user, ClosedReason $reason = ClosedReason::MANUAL, ?CloseReason $closeReason = null, ?string $summary = null): bool
    {
        $closed = DB::transaction(function () use ($ticket, $user, $reason, $closeReason, $summary): bool {
            // Ordem do bot: sessão antes do ticket (como `HandOverTicket`), para os dois não se esperarem em ciclo.
            BotSession::query()->where('ticket_id', $ticket->id)->lockForUpdate()->first();

            $locked = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->first();

            $closed = Ticket::query()
                ->whereKey($ticket->id)
                ->where('status', '<>', TicketStatus::ENCERRADO->value)
                ->update([
                    'status' => TicketStatus::ENCERRADO->value,
                    'closed_at' => now(),
                    'closed_reason' => $reason->value,
                    'close_reason_id' => $closeReason?->id,
                    'close_summary' => $summary,
                    'auto_close_paused_at' => null,
                    'updated_at' => now(),
                ]) === 1;

            if ($closed) {
                // Encerrado por quem for, o bot não pode continuar a conversa.
                BotSession::query()->where('ticket_id', $ticket->id)->active()->update(['state' => BotSession::CLOSED, 'waiting' => null, 'expires_at' => null, 'updated_at' => now()]);
                TicketEvent::create([
                    'ticket_id' => $ticket->id,
                    'type' => 'closed',
                    'actor_user_id' => $user?->id,
                    'payload' => array_filter(['reason' => $reason->value, 'close_reason_id' => $closeReason?->id, 'summary' => $summary, 'before' => $locked === null || $user === null ? null : TicketUndoSnapshot::of($locked, closing: true)]),
                ]);
                TicketUpdated::dispatch($ticket->refresh());
            }

            return $closed;
        });

        // Quando fechou, o refresh de dentro da transação já deixou o ticket atualizado.
        if (! $closed) {
            $ticket->refresh();
        }

        return $closed;
    }
}
