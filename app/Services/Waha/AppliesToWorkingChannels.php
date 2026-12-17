<?php

namespace App\Services\Waha;

use App\Enums\ChannelStatus;
use App\Models\Channel;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Aplica um app do WAHA (`apply`) em um canal sem derrubar quem chamou, ou em todos os canais ativos e conectados. */
trait AppliesToWorkingChannels
{
    abstract public function apply(Channel $channel): bool;

    /** O texto do aviso no log quando `apply` falha. */
    abstract protected function failureMessage(): string;

    public function applyQuietly(Channel $channel): void
    {
        try {
            $this->apply($channel);
        } catch (Throwable $e) {
            Log::warning($this->failureMessage(), ['channel' => $channel->id, 'error' => $e->getMessage()]);
        }
    }

    /** @return array{applied: int, unchanged: int, failed: int} */
    public function applyAll(): array
    {
        $result = ['applied' => 0, 'unchanged' => 0, 'failed' => 0];

        $channels = Channel::query()->where('active', true)->where('status', ChannelStatus::WORKING)->get();

        foreach ($channels as $channel) {
            try {
                $result[$this->apply($channel) ? 'applied' : 'unchanged']++;
            } catch (Throwable $e) {
                $result['failed']++;
                Log::warning($this->failureMessage(), ['channel' => $channel->id, 'error' => $e->getMessage()]);
            }
        }

        return $result;
    }
}
