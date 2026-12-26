<?php

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Um contato foi criado ou mudou (nome, foto, ficha): Fila e cabeçalho da conversa se atualizam. Só o id. */
class ContactUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use BroadcastsToInbox;
    use Dispatchable;

    public function __construct(public readonly int $contactId) {}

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
