<?php

namespace App\Actions\Inbox;

use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\BotSession;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Alerts\TicketAlerts;
use App\Services\Bot\LiveSessions;
use App\Services\Inbox\RoutingLocks;
use App\Support\TicketUndoSnapshot;
use Illuminate\Support\Facades\DB;

use function array_filter;
use function trim;

class TransferTicket
{
    /**
     * Devolve o ticket à fila do setor de destino, sem responsável. Falso quando nada mudou: setor que não
     * recebe tickets, ticket já encerrado ou já parado no destino sem dono. `$announce` falso não toca o som de fila (quem
     * chama vai atribuir o ticket em seguida). Saindo da triagem, a sessão do bot acaba (`$endBot` falso é do próprio bot, que já
     * cuida da sessão dele).
     */
    public function __invoke(Ticket $ticket, ?User $actor, Sector $to, ?string $note = null, bool $announce = true, bool $endBot = true): bool
    {
        // Normalizada uma vez: só espaços vira nulo; `"0"` segue gravada (por isso não é `?:`).
        $text = trim((string) $note);
        $text = $text === '' ? null : $text;

        // Lido antes da transação: na repetição após deadlock o refresh() já mexeu no modelo, e a trava da sessão não pode sumir.
        $pending = $ticket->status === TicketStatus::PENDENTE;

        return DB::transaction(function () use ($ticket, $actor, $to, $text, $announce, $endBot, $pending): bool {
            // Ordem de travas igual à da automação e do HandOverTicket (sessão, setor, ticket): outra ordem faz deadlock.
            $this->lockBotSession($ticket, $endBot && $pending);

            // O setor é relido com trava antes do ticket (mesma ordem do DeleteSector): o modelo recebido pode estar velho.
            if (RoutingLocks::receivingSector($to->id) === null) {
                return false;
            }

            // Dono e setor de antes vêm da linha travada, não do modelo recebido (que pode estar velho).
            $locked = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->first(['id', 'contact_id', 'channel_id', 'status', 'sector_id', 'assigned_user_id']);
            $wasPending = $locked?->status === TicketStatus::PENDENTE;

            $moved = Ticket::query()
                ->whereKey($ticket->id)
                ->where('status', '<>', TicketStatus::ENCERRADO->value)
                ->where(fn ($q) => $q
                    ->whereNull('sector_id')
                    ->orWhere('sector_id', '<>', $to->id)
                    ->orWhereNotNull('assigned_user_id')
                    ->orWhere('status', TicketStatus::PENDENTE->value))
                ->update([
                    'sector_id' => $to->id,
                    'assigned_user_id' => null,
                    'status' => TicketStatus::AGUARDANDO->value,
                    'updated_at' => now(),
                    // Saindo da triagem automática o cliente passa a esperar um humano: o relógio de SLA começa agora.
                    ...($wasPending ? ['waiting_since' => now(), 'sla_warn_at' => null, 'sla_due_at' => null, 'sla_warned_at' => null, 'sla_breached_at' => null] : []),
                ]) === 1;

            if ($moved) {
                $this->record($ticket, $actor, $to, $locked, $text);

                if ($endBot && $wasPending) {
                    LiveSessions::abandonByTeam($ticket->id);
                }
            }

            $ticket->refresh();

            if ($moved) {
                TicketUpdated::dispatch($ticket);

                if ($announce) {
                    app(TicketAlerts::class)->queued($ticket, $actor?->id);
                }
            }

            return $moved;
        }, attempts: 3); // A ordem de travas com o bot pode dar deadlock raro; o retry só age fora de transação.
    }

    /**
     * Só o pendente tem bot vivo, e nada devolve um ticket a pendente. Quem criar uma reabertura para pendente revisa esta trava.
     */
    private function lockBotSession(Ticket $ticket, bool $lock): void
    {
        if ($lock) {
            BotSession::query()->where('ticket_id', $ticket->id)->lockForUpdate()->first();
        }
    }

    private function record(Ticket $ticket, ?User $actor, Sector $to, ?Ticket $locked, ?string $note): void
    {
        TicketEvent::create([
            'ticket_id' => $ticket->id,
            'type' => 'transferred',
            'actor_user_id' => $actor?->id,
            'payload' => array_filter([
                'from_sector' => $locked?->sector_id,
                'to_sector' => $to->id,
                'from_user' => $locked?->assigned_user_id,
                'note' => $note,
                'before' => $locked === null || $actor === null ? null : TicketUndoSnapshot::of($locked),
            ], fn ($value) => $value !== null),
        ]);
    }
}
