<?php

namespace App\Events;

use App\Models\Ticket;
use Illuminate\Broadcasting\PrivateChannel;

class TicketUpdated extends InboxEvent
{
    private readonly int $contactId;

    public function __construct(Ticket $ticket)
    {
        parent::__construct($ticket->id, null, $ticket->assigned_user_id);

        $this->contactId = $ticket->contact_id;
    }

    /**
     * A Fila e a conversa aberta ouvem; o responsável não tem ouvinte de `ticket.updated` no `users.N`.
     *
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('inbox'), new PrivateChannel('ticket.'.$this->ticketId)];
    }

    /**
     * O contato deixa a ficha ignorar o ticket de outro contato sem consultar o banco. O texto nunca viaja.
     *
     * @return array<string, int|string|null>
     */
    public function broadcastWith(): array
    {
        return [...parent::broadcastWith(), 'contact_id' => $this->contactId];
    }

    protected function type(): string
    {
        return 'ticket.updated';
    }
}
