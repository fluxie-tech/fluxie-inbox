<?php

namespace App\Support;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** O que o menu lateral mostra além dos links: pendências do usuário. */
class SidebarState
{
    /** @return array{breached: int, unread: int} */
    public function counts(User $user): array
    {
        return [
            // A mesma conta do aviso da Fila (`TicketQueueQuery::urgency`).
            'breached' => Ticket::query()->slaOverdueFor($user)->count(),
            'unread' => $this->unread($user),
        ];
    }

    /**
     * As conversas com selo de não lidas que a pessoa vê na Fila: o "(N)" do título da aba. Segue o selo do card (`TicketQueue::withUnread`) e a
     * lista Todas, que deixa a Automação (pendentes) de fora.
     */
    public function unread(User $user): int
    {
        $tickets = Ticket::query()->open()->visibleTo($user)->where('status', '<>', TicketStatus::PENDENTE->value)->tap(TicketQueue::withUnread(...));

        return DB::query()->fromSub($tickets, 'tickets')->where('unread', '>', 0)->count();
    }
}
