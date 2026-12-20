<?php

namespace App\Actions\Inbox;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Events\TicketSeen;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\Presence;

use function assert;
use function is_int;

/**
 * O atendente viu a conversa: zera as não lidas da Fila. Só vale para o responsável do ticket (ou para quem abre um ticket sem
 * responsável); quem só espia (supervisor, admin) não zera o contador de quem atende. O cliente não recebe "visto" aqui: ele sai só
 * quando o atendente responde ({@see Presence::before}).
 */
class MarkTicketSeenByAgent
{
    /** @return bool Gravou um visto novo (havia mensagem do cliente por ler). */
    public function __invoke(Ticket $ticket, User $by, bool $announce = true): bool
    {
        if (! $ticket->isMineOrUnassigned($by) || $ticket->status === TicketStatus::ENCERRADO) {
            return false;
        }

        // A marca é o id da última mensagem do cliente lida AGORA: o que chegar depois tem id maior e segue não lido (sem corrida,
        // nem com duas mensagens no mesmo segundo). Sem mensagem do cliente depois da marca não há o que zerar: nada de gravar
        // nem de avisar a Fila. `$announce` falso: quem chama já avisa a Fila por outro evento (o `MessageCreated`).
        $latestId = $ticket->messages()->where('direction', MessageDirection::IN->value)->max('id');
        assert($latestId === null || is_int($latestId));
        $seenId = $ticket->agent_seen_message_id;

        if ($ticket->agent_seen_at !== null && ($latestId === null || ($seenId !== null && $latestId <= $seenId))) {
            return false;
        }

        // Consulta direta: o visto não é uma edição do ticket (não mexe em `updated_at`).
        Ticket::query()->whereKey($ticket->id)->update(['agent_seen_at' => now(), 'agent_seen_message_id' => $latestId]);
        $ticket->refresh();

        if ($announce) {
            TicketSeen::dispatch($ticket->id);
        }

        return true;
    }
}
