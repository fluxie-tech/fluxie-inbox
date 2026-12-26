<?php

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** O estado de um canal do WhatsApp mudou: a faixa de todas as telas se atualiza. Só ids e o nome do estado. */
class ChannelStatusChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use BroadcastsToInbox;
    use Dispatchable;

    public function __construct(public readonly int $channelId, public readonly string $status) {}

    public function broadcastAs(): string
    {
        return 'channel.status';
    }

    /** @return array<string, int|string> */
    public function broadcastWith(): array
    {
        return ['channel_id' => $this->channelId, 'status' => $this->status];
    }
}
