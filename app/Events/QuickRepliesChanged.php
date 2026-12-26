<?php

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** As respostas rápidas (ou quem as vê: setor apagado, setores ou papel de um usuário) mudaram: os compositores abertos relêem a lista. Sem payload. */
class QuickRepliesChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use BroadcastsToInbox;
    use Dispatchable;

    public function broadcastAs(): string
    {
        return 'quick-replies.changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [];
    }
}
