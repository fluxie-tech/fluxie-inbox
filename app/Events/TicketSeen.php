<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;

/** Alguém zerou as não lidas de um ticket: só a Fila precisa redesenhar o selo, então vai só ao canal `inbox`. */
final class TicketSeen extends InboxEvent
{
    use InteractsWithSockets;

    public function __construct(int $ticketId)
    {
        parent::__construct($ticketId);
        // A aba que abriu a conversa já escondeu o selo; o `X-Socket-ID` do request do Livewire a exclui do broadcast.
        $this->dontBroadcastToCurrentUser();
    }

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('inbox')];
    }

    protected function type(): string
    {
        return 'ticket.seen';
    }
}
