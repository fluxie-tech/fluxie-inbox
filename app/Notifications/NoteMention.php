<?php

namespace App\Notifications;

use App\Models\TicketNote;

final class NoteMention extends AlertNotification
{
    public function __construct(private readonly TicketNote $note) {}

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'mention', 'level' => 'comum', 'ticket_id' => $this->note->ticket_id, 'note_id' => $this->note->id];
    }
}
