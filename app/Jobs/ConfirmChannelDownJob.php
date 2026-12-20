<?php

namespace App\Jobs;

use App\Models\Channel;
use App\Services\Alerts\ChannelAlerts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Roda 60 s depois de o canal sair de WORKING e anuncia a queda se ela ainda existe. Uma oscilação que já voltou, ou uma
 * segunda queda que ainda não completou a tolerância, não anuncia nada.
 */
class ConfirmChannelDownJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $channelId)
    {
        $this->onQueue('realtime');
    }

    public function handle(ChannelAlerts $alerts): void
    {
        $channel = Channel::query()->find($this->channelId);

        // `down_since` é o início da queda de agora: se for mais novo que a tolerância, este job é de uma queda anterior.
        // Canal desativado ou de volta a WORKING é barrado no `confirmDown`, que confere isso no banco ao reivindicar o aviso.
        if ($channel === null || $channel->down_since === null || $channel->down_since->gt(now()->subSeconds(ChannelAlerts::GRACE_SECONDS))) {
            return;
        }

        $alerts->confirmDown($channel);
    }
}
