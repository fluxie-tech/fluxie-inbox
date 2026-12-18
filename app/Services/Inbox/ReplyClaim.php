<?php

namespace App\Services\Inbox;

use App\Actions\Inbox\ClaimTicket;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Str;

use function trim;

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

        return $this->lost($user, $ticket);
    }

    /**
     * O aviso de quem não conseguiu assumir: "Você já assumiu" se a conversa é do próprio usuário (a mesma pessoa em outra aba),
     * senão o primeiro nome de quem ficou com ela. Sem responsável (voltou ao bot, usuário inativado) ninguém assumiu: só não dá mais.
     */
    public function lost(User $user, Ticket $ticket): string
    {
        if ($ticket->assigned_user_id === $user->id) {
            return 'Você já assumiu esta conversa.';
        }

        if ($ticket->assigned_user_id === null) {
            return 'Esta conversa não está mais disponível para assumir.';
        }

        $name = $ticket->assignee?->name;
        $first = $name === null ? null : Str::before(trim($name), ' ');

        // Quem vê todos os setores não perdeu corrida: a barra pede "Assumir de <nome>" (takeover) antes de responder.
        if ($user->canSeeAllSectors()) {
            return 'Conversa de '.($first ?? 'outra pessoa').'. Assuma antes de responder.';
        }

        return ($first ?? 'Outra pessoa').' assumiu esta conversa antes de você.';
    }
}
