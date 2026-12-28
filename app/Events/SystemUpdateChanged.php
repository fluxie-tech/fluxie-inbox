<?php

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A atualização do sistema começou (`running`), vai trocar o app em `seconds` (`restarting`) ou acabou (`idle`): a faixa de todas as telas. */
class SystemUpdateChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use BroadcastsToInbox;
    use Dispatchable;

    public function __construct(public readonly string $state, public readonly int $seconds = 0) {}

    public function broadcastAs(): string
    {
        return 'system.update';
    }

    /** @return array{state: string, seconds: int} */
    public function broadcastWith(): array
    {
        return ['state' => $this->state, 'seconds' => $this->seconds];
    }
}
