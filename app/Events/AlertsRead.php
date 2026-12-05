<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\Auth;

/** O usuário marcou os alertas como lidos numa aba: o sino das outras abas dele se relê. Só o id do usuário, no canal dele. */
class AlertsRead implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(public readonly int $userId)
    {
        // A aba que marcou já se atualizou; o `X-Socket-ID` do request do Livewire a exclui do broadcast.
        $this->dontBroadcastToCurrentUser();
    }

    /** Avisa as outras abas do usuário logado, e só se alguma notificação mudou de fato. */
    public static function ifChanged(int $changed): void
    {
        $user = Auth::user();

        if ($changed > 0 && $user !== null) {
            self::dispatch($user->id);
        }
    }

    public function broadcastQueue(): string
    {
        return 'realtime';
    }

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('users.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'alerts.read';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [];
    }
}
