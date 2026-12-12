<?php

namespace App\Policies;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;

class TicketPolicy
{
    public function view(User $user, Ticket $ticket): bool
    {
        return Ticket::query()->readableBy($user)->whereKey($ticket->id)->exists();
    }

    /** Anotar: quem vê o ticket, enquanto ele não está encerrado. A nota é da equipe e não depende de poder responder. */
    public function note(User $user, Ticket $ticket): bool
    {
        return $user->active
            && $ticket->status !== TicketStatus::ENCERRADO
            && $this->view($user, $ticket);
    }

    public function claim(User $user, Ticket $ticket): bool
    {
        return $user->active
            && $ticket->assigned_user_id === null
            && $ticket->status->inHumanQueue()
            && $user->canHandleSector($ticket->sector_id);
    }

    /**
     * Escrever ao cliente: só o dono do ticket, nem supervisor nem admin em ticket de outro (antes, assumir: takeover).
     * Conversa sem dono não passa aqui: quem pode assumir responde pelo ReplyClaim.
     */
    public function reply(User $user, Ticket $ticket): bool
    {
        return $user->active
            && $ticket->status === TicketStatus::EM_ATENDIMENTO
            && $ticket->assigned_user_id === $user->id
            && $ticket->channel?->active === true;
    }

    public function close(User $user, Ticket $ticket): bool
    {
        return $user->active
            && $ticket->status !== TicketStatus::ENCERRADO
            && ($ticket->assigned_user_id === $user->id || $user->canSeeAllSectors());
    }

    /** Desfazer a transferência ou o encerramento: só quem fez a ação, e enquanto estiver ativo. */
    public function undo(User $user, TicketEvent $event): bool
    {
        return $user->active && $event->actor_user_id !== null && $event->actor_user_id === $user->id;
    }

    /**
     * Mandar o ticket para outro setor: o responsável (se a opção dele estiver ligada), supervisor e admin.
     */
    public function transfer(User $user, Ticket $ticket): bool
    {
        return $user->active
            && $ticket->status !== TicketStatus::ENCERRADO
            && ($user->canSeeAllSectors() || $ticket->status === TicketStatus::PENDENTE || ($user->can_transfer && $ticket->assigned_user_id === $user->id));
    }

    /**
     * Escolher quem fica com o ticket ao transferir: quem pode transferir e é supervisor/admin ou tem a chave.
     */
    public function transferToPerson(User $user, Ticket $ticket): bool
    {
        return $this->transfer($user, $ticket) && ($user->canSeeAllSectors() || $user->can_transfer);
    }

    /**
     * Tomar para si o ticket que está com outro responsável. O atendente só toma de colega do próprio setor e
     * só com a opção "pode transferir" ligada; supervisor e admin tomam de qualquer um.
     */
    public function takeover(User $user, Ticket $ticket): bool
    {
        return $user->active
            && $ticket->status === TicketStatus::EM_ATENDIMENTO
            && $ticket->assigned_user_id !== null
            && $ticket->assigned_user_id !== $user->id
            && ($user->canSeeAllSectors() || ($user->can_transfer && $ticket->sector_id !== null && $user->canHandleSector($ticket->sector_id)));
    }
}
