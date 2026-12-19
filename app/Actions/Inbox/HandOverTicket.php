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

class HandOverTicket
{
    /**
     * Entrega o ticket a uma pessoa, opcionalmente em outro setor, numa transação só. `$to` nulo ou igual ao setor atual mantém o
     * setor (evento `reassigned`); outro setor grava um `transferred`. Falso quando a pessoa não pode atender o setor final
     * (inativa ou de fora), o setor não recebe tickets, o ticket está encerrado ou nada mudaria.
     */
    public function __invoke(Ticket $ticket, User $actor, ?Sector $to, User $person, ?string $note = null): bool
    {
        $newSectorId = $to !== null && $to->id !== $ticket->sector_id ? $to->id : null;

        // Normalizada uma vez: só espaços vira nulo; `"0"` segue gravada (por isso não é `?:`).
        $text = trim((string) $note);
        $text = $text === '' ? null : $text;

        if (! $this->canTake($person, $newSectorId)) {
            return false;
        }

        // Lido antes da transação: na repetição após deadlock o refresh() já mexeu no modelo, e a trava da sessão não pode sumir.
        $pending = $ticket->status === TicketStatus::PENDENTE;

        return DB::transaction(function () use ($ticket, $actor, $newSectorId, $person, $text, $pending): bool {
            // Ordem de travas igual à da automação (sessão, setor, ticket): outra ordem faz deadlock quando as duas correm juntas.
            $this->lockBotSession($ticket, $pending);

            // O setor é relido com trava antes do ticket (mesma ordem do DeleteSector): o modelo recebido pode estar velho.
            if ($newSectorId !== null && RoutingLocks::receivingSector($newSectorId) === null) {
                return false;
            }

            // Dono e setor de antes vêm da linha travada, não do modelo recebido (que pode estar velho).
            $locked = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->first(['id', 'contact_id', 'channel_id', 'status', 'sector_id', 'assigned_user_id']);
            $wasPending = $locked?->status === TicketStatus::PENDENTE;

            // Mantendo o setor, vale o setor real do banco: o modelo recebido pode ter ficado velho antes da trava.
            if ($newSectorId === null && ! $person->canHandleSector($locked?->sector_id)) {
                return false;
            }

            $changed = $this->moveToPerson($ticket, $newSectorId, $person, $wasPending);

            $this->recordChange($changed, $ticket, $actor, $locked, $newSectorId, $person, $text, $wasPending);

            $previousOwner = $locked?->assigned_user_id;
            $ticket->refresh();

            if ($changed) {
                $this->announce($ticket, $actor, $person, $previousOwner);
            }

            return $changed;
        }, attempts: 3); // A ordem de travas com o bot pode dar deadlock raro; o retry só age fora de transação.
    }

    /**
     * Só o pendente tem bot vivo, e nada devolve um ticket a pendente. Quem criar uma reabertura para pendente revisa esta trava.
     */
    private function lockBotSession(Ticket $ticket, bool $pending): void
    {
        if ($pending) {
            BotSession::query()->where('ticket_id', $ticket->id)->lockForUpdate()->first();
        }
    }

    /** Pessoa ativa que atende o setor de destino; sem troca de setor vale o da linha travada, conferido na transação. */
    private function canTake(User $person, ?int $newSectorId): bool
    {
        return $person->active && ($newSectorId === null || $person->canHandleSector($newSectorId));
    }

    /** Grava o novo dono (e o setor, se mudou); falso quando nada mudaria ou o ticket está encerrado. */
    private function moveToPerson(Ticket $ticket, ?int $newSectorId, User $person, bool $wasPending): bool
    {
        return Ticket::query()
            ->whereKey($ticket->id)
            ->where('status', '<>', TicketStatus::ENCERRADO->value)
            ->where(fn ($q) => $q
                ->whereNull('assigned_user_id')
                ->orWhere('assigned_user_id', '<>', $person->id)
                ->when($newSectorId !== null, fn ($q) => $q->orWhereNull('sector_id')->orWhere('sector_id', '<>', $newSectorId)))
            ->update([
                ...($newSectorId !== null ? ['sector_id' => $newSectorId] : []),
                'assigned_user_id' => $person->id,
                'status' => TicketStatus::EM_ATENDIMENTO->value,
                'updated_at' => now(),
                // Saindo da triagem automática o cliente passa a esperar um humano: o relógio de SLA começa agora.
                ...($wasPending ? ['waiting_since' => now(), 'sla_warn_at' => null, 'sla_due_at' => null, 'sla_warned_at' => null, 'sla_breached_at' => null] : []),
            ]) === 1;
    }

    private function announce(Ticket $ticket, User $actor, User $person, ?int $previousOwner): void
    {
        TicketUpdated::dispatch($ticket);

        if ($previousOwner !== $person->id) {
            app(TicketAlerts::class)->assigned($ticket, $person, $actor);
        }
    }

    private function recordChange(bool $changed, Ticket $ticket, User $actor, ?Ticket $locked, ?int $newSectorId, User $person, ?string $note, bool $wasPending): void
    {
        if ($changed) {
            $this->record($ticket, $actor, $locked, $newSectorId, $person, $note);
            $this->abandonBot($ticket, $wasPending);
        }
    }

    private function abandonBot(Ticket $ticket, bool $wasPending): void
    {
        if (! $wasPending) {
            return;
        }

        LiveSessions::abandonByTeam($ticket->id);
    }

    private function record(Ticket $ticket, User $actor, ?Ticket $locked, ?int $newSectorId, User $person, ?string $note): void
    {
        $payload = $newSectorId !== null
            ? ['from_sector' => $locked?->sector_id, 'to_sector' => $newSectorId, 'from_user' => $locked?->assigned_user_id, 'to_user' => $person->id]
            : ['from_user' => $locked?->assigned_user_id, 'to_user' => $person->id];

        TicketEvent::create([
            'ticket_id' => $ticket->id,
            'type' => $newSectorId !== null ? 'transferred' : 'reassigned',
            'actor_user_id' => $actor->id,
            'payload' => array_filter([...$payload, 'note' => $note, 'before' => $locked === null ? null : TicketUndoSnapshot::of($locked)], fn ($value) => $value !== null),
        ]);
    }
}
