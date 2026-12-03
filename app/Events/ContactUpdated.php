<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Um contato foi criado ou mudou (nome, foto, ficha): Fila e cabeçalho da conversa se atualizam. Só o id. */
class ContactUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $contactId) {}

    public function broadcastQueue(): string
    {
        return 'realtime';
    }

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('inbox')];
    }

    public function broadcastAs(): string
    {
        return 'contact.updated';
    }

    /** @return array<string, int> */
    public function broadcastWith(): array
    {
        return ['contact_id' => $this->contactId];
    }
}
