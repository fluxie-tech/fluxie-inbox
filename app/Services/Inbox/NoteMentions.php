<?php

namespace App\Services\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Notifications\NoteMention;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

use function array_values;

/**
 * Quem pode ser mencionado numa nota: ativo, não o autor e com `view` no ticket. A regra do `view` (TicketPolicy) vira uma
 * consulta só, em vez de uma por pessoa; NoteMentionTest confere que bate com `can('view')` em cada status e setor.
 */
final class NoteMentions
{
    /** @return Collection<int, User> */
    public function candidates(Ticket $ticket, User $author): Collection
    {
        return $this->mentionableQuery($ticket, $author)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Dos ids vindos do navegador, só os que o servidor confirma como mencionáveis.
     *
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    public function valid(Ticket $ticket, User $author, array $ids): array
    {
        return $ids === [] ? [] : array_values($this->mentionableQuery($ticket, $author)->whereKey($ids)->orderBy('name')->get(['id'])->map(fn (User $u): int => $u->id)->all());
    }

    public function notify(TicketNote $note): void
    {
        $users = User::query()->whereKey($note->mentions ?? [])->get();

        foreach ($users as $user) {
            $user->notify(new NoteMention($note));
        }
    }

    /** @return Builder<User> */
    private function mentionableQuery(Ticket $ticket, User $author): Builder
    {
        return User::query()->where('active', true)->whereKeyNot($author->id)
            ->where(fn (Builder $q) => $this->canView($q, $ticket));
    }

    /** @param  Builder<User>  $q */
    private function canView(Builder $q, Ticket $ticket): void
    {
        $inSector = fn (Builder $members) => $members->whereHas('sectors', fn ($s) => $s->whereKey($ticket->sector_id));

        // Supervisor e admin veem tudo; o responsável vê o ticket em qualquer status; a triagem do bot é de todos.
        $q->where('role', '<>', UserRole::ATENDENTE->value)
            ->orWhere('id', $ticket->assigned_user_id);

        if ($ticket->status === TicketStatus::PENDENTE || ($ticket->status === TicketStatus::AGUARDANDO && $ticket->sector_id === null)) {
            $q->orWhereRaw('true');
        } elseif ($ticket->sector_id !== null) {
            $q->orWhere($inSector);
        }
    }
}
