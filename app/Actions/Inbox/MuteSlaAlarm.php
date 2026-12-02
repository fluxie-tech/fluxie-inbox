<?php

namespace App\Actions\Inbox;

use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Silencia (ou religa) o alarme repetido do SLA estourado de um ticket, até a próxima resposta. Quem chama autoriza. */
class MuteSlaAlarm
{
    /** Devolve se mudou: falso com o ticket encerrado, já no estado pedido ou, para silenciar, sem SLA estourado. */
    public function __invoke(Ticket $ticket, User $by, bool $muted): bool
    {
        $changed = DB::transaction(function () use ($ticket, $by, $muted): bool {
            $locked = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status === TicketStatus::ENCERRADO || $locked->isSlaAlarmMuted() === $muted
                || ($muted && $locked->slaState() !== 'estourou')) {
                return false;
            }

            $locked->forceFill(['sla_alarm_muted_at' => $muted ? now() : null])->save();
            TicketEvent::create([
                'ticket_id' => $locked->id,
                'type' => $muted ? 'sla_alarm_muted' : 'sla_alarm_unmuted',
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
