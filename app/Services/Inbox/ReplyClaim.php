<?php

namespace App\Services\Inbox;

use App\Actions\Inbox\ClaimTicket;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Responder uma conversa sem dono assume-a: o campo de resposta aparece para quem pode assumir (nenhum colega nela) e o envio
 * assume e só então envia. Aqui ficam a autorização do campo e o assumir do envio.
 */
final class ReplyClaim
{
    /**
     * Quem usa o campo: quem já pode responder (falso) ou quem pode assumir para responder (verdadeiro, o envio assume antes).
     * Com o responsável já definido, quem poderia atender o setor segue ao assumir, que perde e avisa quem ficou (a corrida entre a
     * tela e o envio). O resto é 403: pendente, setor alheio, canal desativado.
     */
    public function needed(User $user, Ticket $ticket): bool
    {
        if ($user->can('reply', $ticket)) {
            return false;
        }

        $open = $ticket->assigned_user_id === null
            ? $user->can('claim', $ticket)
            : $user->active && $ticket->status === TicketStatus::EM_ATENDIMENTO && $user->canHandleSector($ticket->sector_id);

        abort_unless($open && $ticket->channel?->active === true, 403);

        return true;
    }

    /** O assumir. Devolve o aviso quando outra pessoa ficou com a conversa antes, ou nulo quando ela é do usuário. */
    public function claim(User $user, Ticket $ticket): ?string
    {
        if ((new ClaimTicket)($ticket, $user)) {
            return null;
        }

        return $this->lost($ticket);
    }

    /** O aviso de quem perdeu a corrida: o primeiro nome de quem ficou com a conversa, ou "Outra pessoa" se ninguém ficou. */
    public function lost(Ticket $ticket): string
    {
        $name = $ticket->assignee?->name;

        return ($name === null ? 'Outra pessoa' : Str::before(trim($name), ' ')).' assumiu esta conversa antes de você.';
    }
}
