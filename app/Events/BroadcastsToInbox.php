<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;

/** Aviso leve para todas as telas: canal privado `inbox`, na fila `realtime`. */
trait BroadcastsToInbox
{
    public function broadcastQueue(): string
    {
        return 'realtime';
    }

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('inbox')];
    }
}
