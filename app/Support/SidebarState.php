<?php

namespace App\Support;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

/** O que o menu lateral mostra além dos links: pendências do usuário. */
class SidebarState
{
    /** @return array{waiting: int, breached: int} */
    public function counts(User $user): array
    {
        $visible = fn () => Ticket::query()->open()->visibleTo($user);

        return [
            'waiting' => $visible()->where('status', TicketStatus::AGUARDANDO->value)->count(),
            'breached' => Ticket::query()->slaBreachedFor($user)->count(),
        ];
    }
}
