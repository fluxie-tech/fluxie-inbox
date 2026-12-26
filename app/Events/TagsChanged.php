<?php

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Uma etiqueta foi renomeada, mudou de cor ou foi apagada em Configurações: as telas abertas relêem as etiquetas. Sem payload. */
class TagsChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use BroadcastsToInbox;
    use Dispatchable;

    public function broadcastAs(): string
    {
        return 'tags.changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [];
    }
}
