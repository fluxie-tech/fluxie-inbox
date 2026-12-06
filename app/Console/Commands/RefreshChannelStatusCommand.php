<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Services\Waha\ChannelLink;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class RefreshChannelStatusCommand extends Command
{
    protected $signature = 'app:refresh-channel-status';

    protected $description = 'Reconsulta no WAHA o status de cada canal ativo';

    /** Rede de segurança do webhook `session.status`, que pode se perder se o app ficar fora do ar mais que as repetições do WAHA. */
    public function handle(ChannelLink $link): int
    {
        Channel::query()->where('active', true)->each(function (Channel $channel) use ($link): void {
            try {
                $link->refresh($channel);
            } catch (Throwable $exception) {
                Log::warning('Reconsulta do status do canal falhou', ['channel_id' => $channel->id, 'error' => $exception->getMessage()]);
            }
        });

        return self::SUCCESS;
    }
}
