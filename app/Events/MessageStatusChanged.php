<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;

class MessageStatusChanged extends InboxEvent
{
    public function __construct(Message $message)
    {
        parent::__construct($message->ticket_id, $message->id, $message->loadMissing('ticket')->ticket?->assigned_user_id);
    }

    /**
     * O status só interessa à conversa aberta: não vai à Fila nem ao responsável.
     *
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('ticket.'.$this->ticketId)];
    }

    protected function type(): string
    {
        return 'message.status';
    }
}
