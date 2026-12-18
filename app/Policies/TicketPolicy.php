<?php

namespace App\Policies;

use App\Enums\ClosedReason;
use App\Enums\TicketStatus;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Settings\AutoCloseSettings;
use Illuminate\Database\Eloquent\Builder;

use function in_array;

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
     * Reabrir o encerrado: dentro da janela de "Reabrir até N horas", sem ser importado nem mesclado, só o mais recente do par
     * contato e canal (nenhum mais novo, nenhum outro aberto), com o setor ainda recebendo e quem reabre podendo atender nele.
     * A ação repete esta regra sob as travas; aqui ela só decide se o botão aparece.
     */
    public function reopen(User $user, Ticket $ticket): bool
    {
        $hours = AutoCloseSettings::reopenHours();

        return $user->active
            && $ticket->status === TicketStatus::ENCERRADO
            && ! in_array($ticket->closed_reason, [ClosedReason::IMPORTADO, ClosedReason::MESCLADO], true)
            && $hours > 0 && $ticket->closed_at !== null && ! $ticket->closed_at->lt(now()->subHours($hours))
            && ($ticket->sector_id === null || Sector::query()->whereKey($ticket->sector_id)->receivingTickets()->exists())
            && $user->canHandleSector($ticket->sector_id)
            && ! $this->hasNewerOrOpenSibling($ticket);
    }

    /** Outro ticket do par contato e canal que vem depois (fora importado e mesclado) ou que está aberto. */
    private function hasNewerOrOpenSibling(Ticket $ticket): bool
    {
        return Ticket::query()
            ->where('contact_id', $ticket->contact_id)
            ->where('channel_id', $ticket->channel_id)
            ->whereKeyNot($ticket->id)
            ->where(fn (Builder $q) => $q
                ->where('status', '<>', TicketStatus::ENCERRADO->value)
                ->orWhere(fn (Builder $newer) => $newer->where('id', '>', $ticket->id)
                    ->where(fn (Builder $reason) => $reason->whereNull('closed_reason')->orWhereNotIn('closed_reason', [ClosedReason::IMPORTADO->value, ClosedReason::MESCLADO->value]))))
            ->exists();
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
