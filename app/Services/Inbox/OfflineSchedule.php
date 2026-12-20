<?php

namespace App\Services\Inbox;

use App\Jobs\GoOfflineJob;
use App\Models\Channel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * O `offline` pendente do canal: um token na chave e um job com atraso. Agendar de novo troca o token, então o job
 * anterior perde a vez (`isCurrent` falha para ele).
 */
class OfflineSchedule
{
    /** Quanto tempo sem envios antes de voltar a "offline". */
    public const OFFLINE_AFTER_SECONDS = 45;

    /** Ajuste fino: o tamanho do token que identifica o agendamento. */
    private const TOKEN_LENGTH = 16;

    /** Folga do token além do atraso do job. */
    private const TOKEN_GRACE_SECONDS = 600;

    public function schedule(Channel $channel, ?int $delaySeconds = null): void
    {
        $token = Str::random(self::TOKEN_LENGTH);
        $delay = $delaySeconds ?? self::OFFLINE_AFTER_SECONDS;

        // O token precisa sobreviver ao atraso do job, senão o `offline` da janela do cliente nunca sai.
        Cache::put($this->key($channel->id), $token, now()->addSeconds($delay + self::TOKEN_GRACE_SECONDS));
        GoOfflineJob::dispatch($channel->id, $token)->delay(now()->addSeconds($delay));
    }

    /** O token gravado é este: nenhum agendamento mais novo tomou o lugar do job. */
    public function isCurrent(Channel $channel, string $token): bool
    {
        return Cache::get($this->key($channel->id)) === $token;
    }

    private function key(int $channelId): string
    {
        return "presence-offline:{$channelId}";
    }
}
