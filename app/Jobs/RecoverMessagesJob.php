<?php

namespace App\Jobs;

use App\Models\Channel;
use App\Notifications\MessagesRecovered;
use App\Services\Alerts\AlertRecipients;
use App\Services\Inbox\RecoverMessages;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Recupera as mensagens de uma janela de um canal conectado. Roda na fila `history`, longe da ingestão ao vivo, e só uma
 * por canal de cada vez (a recuperação automática, a manual, a varredura diária e a importação não se atropelam).
 */
class RecoverMessagesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 840;

    /** Erro do WAHA (por exemplo 422 enquanto a sessão reconecta) espera 60 s e desiste na 3ª exceção, em vez de repetir sem pausa. */
    public int $backoff = 60;

    public int $maxExceptions = 3;

    /** O lock de unicidade expira sozinho: um worker morto no meio do job (deploy) não pode travar o canal para sempre. */
    public int $uniqueFor = 900;

    public function __construct(
        public int $channelId,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public bool $manual = false,
        public ?CarbonImmutable $downSince = null,
    ) {
        $this->onQueue('history');
    }

    public static function resultKey(int $channelId): string
    {
        return "recover-result:{$channelId}";
    }

    /** Só a rodada manual: o cartão do canal espera este número (também quando o job sai cedo, para não esperar à toa). */
    private function storeResult(int $messages): void
    {
        if ($this->manual) {
            Cache::put(self::resultKey($this->channelId), $messages, now()->addMinutes(10));
        }
    }

    /** Reenfileira por até 1 h se o canal estiver fora de WORKING naquele instante (oscilação); o limite é de tempo. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHour();
    }

    /** A manual só é a mesma se a janela tem o mesmo tamanho: a automática que está na fila cobre outro período e não responde ao cartão. */
    public function uniqueId(): string
    {
        return $this->manual ? "{$this->channelId}:manual:".(int) $this->from->diffInHours($this->to) : (string) $this->channelId;
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('history:'.$this->channelId))->releaseAfter(60)->expireAfter(900)];
    }

    public function handle(RecoverMessages $recover): void
    {
        $channel = Channel::query()->find($this->channelId);

        if ($channel === null || ! $channel->active) {
            $this->storeResult(0);

            return;
        }

        if (! $channel->isConnected()) {
            $this->release(60);

            return;
        }

        // O aparelho trocou durante a queda: o histórico que o WAHA devolve agora é de outro número.
        if ($this->downSince !== null && $channel->phone_changed_at !== null && $channel->phone_changed_at->gte($this->downSince)) {
            Log::info('Recuperação cancelada: o número do canal mudou durante a queda', ['canal' => $channel->id]);
            $this->storeResult(0);

            return;
        }

        $result = $recover($channel, $this->from, $this->to);

        // A rodada manual deixa o resultado para o cartão do canal (com 0 o sino não avisa: seria alerta sem nada para ver).
        $this->storeResult($result->messages);

        if ($result->messages > 0) {
            Notification::send(app(AlertRecipients::class)->everyone(), new MessagesRecovered($channel, $result->messages, $result->conversations));
        }
    }
}
