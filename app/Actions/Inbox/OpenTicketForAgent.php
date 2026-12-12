<?php

namespace App\Actions\Inbox;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

/** O atendente abriu o ticket na tela: marca como visto (menos o encerrado, que não tem o que ver). */
final class OpenTicketForAgent
{
    public function __construct(private readonly MarkTicketSeenByAgent $seen) {}

    /** @return bool Zerou não lidas (o "(N)" do título muda). */
    public function __invoke(Ticket $ticket, User $by): bool
    {
        return $ticket->status !== TicketStatus::ENCERRADO && ($this->seen)($ticket, $by);
    }
}
