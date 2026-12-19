<?php

namespace App\Support;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

use function is_int;

/** O que o menu lateral mostra além dos links: pendências do usuário. */
class SidebarState
{
    /** @return array{waiting: int, breached: int, unread: int} */
    public function counts(User $user): array
    {
        return [
            ...$this->queueCounts($user),
            'breached' => Ticket::query()->slaBreachedFor($user)->count(),
        ];
    }

    /** As conversas com selo de não lidas que a pessoa vê na Fila: o "(N)" do título da aba. */
    public function unread(User $user): int
    {
        return $this->queueCounts($user)['unread'];
    }

    /**
     * Aguardando e não lidas numa consulta só (o título da aba não custa consulta a mais por evento). As não lidas seguem o selo do card
     * (`TicketQueue::withUnread`) e a lista Todos, que deixa a Automação (pendentes) de fora.
     *
     * @return array{waiting: int, unread: int}
     */
    private function queueCounts(User $user): array
    {
        $tickets = Ticket::query()->open()->visibleTo($user)->select('status')->tap(fn (Builder $q) => TicketQueue::withUnread($q));

        $row = (array) DB::query()->fromSub($tickets, 'tickets')
            ->selectRaw('count(*) filter (where status = ?) as waiting, count(*) filter (where status <> ? and unread > 0) as unread', [TicketStatus::AGUARDANDO->value, TicketStatus::PENDENTE->value])
            ->first();

        return [
            'waiting' => is_int($row['waiting'] ?? null) ? $row['waiting'] : 0,
            'unread' => is_int($row['unread'] ?? null) ? $row['unread'] : 0,
        ];
    }
}
