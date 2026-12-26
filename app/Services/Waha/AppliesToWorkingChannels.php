<?php

namespace App\Services\Waha;

use App\Enums\ChannelStatus;
use App\Models\Channel;
use Illuminate\Support\Facades\Log;
use Throwable;

use function is_array;

/** Aplica um app do WAHA (`apply`) em um canal sem derrubar quem chamou, ou em todos os canais ativos e conectados. */
trait AppliesToWorkingChannels
{
    abstract public function apply(Channel $channel): bool;

    /** @return array<mixed>|null o app da sessão em que `$key` vale `$value` */
    private function findApp(WahaClient $client, string $key, string $value): ?array
    {
        $response = $client->http()->get('/api/apps', ['session' => $client->sessionName()]);
        $client->check($response);
        $found = null;

        foreach ((array) $response->json() as $app) {
            if (is_array($app) && ($app[$key] ?? null) === $value) {
                $found = $app;
            }
        }

        return $found;
    }

    public function applyQuietly(Channel $channel): void
    {
        try {
            $this->apply($channel);
        } catch (Throwable $e) {
            Log::warning(self::FAILURE_MESSAGE, ['channel' => $channel->id, 'error' => $e->getMessage()]);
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
                Log::warning(self::FAILURE_MESSAGE, ['channel' => $channel->id, 'error' => $e->getMessage()]);
            }
        }

        return $result;
    }
}
