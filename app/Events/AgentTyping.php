<?php

namespace App\Events;

use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Um atendente digita ou grava na conversa: os colegas que a têm aberta veem o aviso. Só ids e booleanos, nunca texto. */
class AgentTyping implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $ticketId,
        public readonly int $userId,
        public readonly bool $on,
        public readonly bool $recording,
    ) {}

    public function broadcastQueue(): string
    {
        return 'realtime';
    }

    /** @return array<int, PresenceChannel> */
    public function broadcastOn(): array
    {
        return [new PresenceChannel('ticket.'.$this->ticketId)];
    }

    public function broadcastAs(): string
    {
        return 'agent.typing';
    }

    /** @return array<string, int|bool> */
    public function broadcastWith(): array
    {
        return ['ticket_id' => $this->ticketId, 'user_id' => $this->userId, 'on' => $this->on, 'recording' => $this->recording];
    }
}
