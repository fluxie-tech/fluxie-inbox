<?php

namespace App\Services\Inbox;

use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;

/** O resultado filtrado do histórico ({@see HistorySearch::results()}): a página da lista e as perguntas "isto está no resultado?". */
final readonly class HistoryResults
{
    /** @param  Builder<Ticket>  $query */
    public function __construct(private Builder $query) {}

    /** @return Paginator<int, Ticket> A página da lista, com o que a tela desenha de cada ticket. */
    public function page(int $perPage): Paginator
    {
        return (clone $this->query)->with(['contact.tags', 'sector', 'assignee', 'closeReason'])->simplePaginate($perPage);
    }

    public function hasTicket(int $ticketId): bool
    {
        return (clone $this->query)->whereKey($ticketId)->exists();
    }

    public function hasContact(int $contactId): bool
    {
        return (clone $this->query)->where('contact_id', $contactId)->exists();
    }
}
