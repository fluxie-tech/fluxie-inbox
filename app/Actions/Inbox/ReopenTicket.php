<?php

namespace App\Actions\Inbox;

use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Policies\TicketPolicy;
use App\Services\Inbox\RoutingLocks;
use Illuminate\Support\Facades\DB;

use function assert;

class ReopenTicket
{
    /**
     * Reabre o ticket encerrado para `$by`, que vira o responsável. Falso quer dizer recusado, sem mudar nada: a regra é a de
     * `TicketPolicy::reopen`, conferida de novo sob as travas (a tela pode estar velha). A Automação não volta: o ticket vai a
     * `em_atendimento`, nunca a `pendente`.
     */
    public function __invoke(Ticket $ticket, User $by): bool
    {
        $reopened = DB::transaction(function () use ($ticket, $by): bool {
            // Ordem de travas da casa (como a ingestão, o Desfazer e o DeleteSector): abertura do par, setor, ticket.
            RoutingLocks::opening($ticket->contact_id, $ticket->channel_id);

            // Só a trava (FOR SHARE) do setor: o DeleteSector espera esta transação. Que o setor ainda receba é regra da policy, abaixo.
            if ($ticket->sector_id !== null) {
                RoutingLocks::receivingSector($ticket->sector_id);
            }

            $locked = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->first();

            if ($locked === null || ! app(TicketPolicy::class)->reopen($by, $locked)) {
                return false;
            }

            $this->restart($locked, $by);

            return true;
        });

        if ($reopened) {
            TicketUpdated::dispatch($ticket->refresh());
        }

        return $reopened;
    }

    private function restart(Ticket $ticket, User $by): void
    {
        // A policy só deixa reabrir ticket com `closed_at`.
        assert($ticket->closed_at !== null);

        $previous = [
            'closed_at' => $ticket->closed_at->utc()->toIso8601String(),
            'closed_reason' => $ticket->closed_reason?->value,
            'close_reason_id' => $ticket->close_reason_id,
            'close_summary' => $ticket->close_summary,
            'assigned_user_id' => $ticket->assigned_user_id,
        ];

        // O cliente que estava sem resposta espera desde agora: o tempo encerrado não conta contra a equipe. Se a última
        // mensagem foi nossa, não há espera até o cliente escrever (e o passo "adotar" do SlaClock não a traz de volta).
        $waiting = $ticket->last_inbound_at !== null && ($ticket->last_outbound_at === null || $ticket->last_inbound_at->gt($ticket->last_outbound_at));

        $ticket->forceFill([
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $by->id,
            'closed_at' => null,
            'closed_reason' => null,
            'close_reason_id' => null,
            'close_summary' => null,
            'auto_close_warned_at' => null,
            'reopened_at' => now(),
            'waiting_since' => $waiting ? now() : null,
            'sla_warn_at' => null,
            'sla_due_at' => null,
            'sla_warned_at' => null,
            'sla_breached_at' => null,
            'sla_alarm_muted_at' => null,
        ])->save();

        TicketEvent::create([
            'ticket_id' => $ticket->id,
            'type' => 'reopened',
            'actor_user_id' => $by->id,
            // Aninhado: a linha do tempo não lê como setor ou pessoa. Só ids e o texto do resumo, sem nomes.
            'payload' => ['previous' => $previous],
        ]);
    }
}
