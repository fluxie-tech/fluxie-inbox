<?php

namespace App\Jobs;

use App\Enums\ChannelStatus;
use App\Models\Channel;
use App\Models\WahaEvent;
use App\Services\Inbox\ApplyAck;
use App\Services\Inbox\ApplyMessageChange;
use App\Services\Inbox\CallReplyEcho;
use App\Services\Inbox\IngestMessage;
use App\Services\Waha\ChannelPhone;
use App\Services\Waha\WahaClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class HandleWahaEvent implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    /** O WAHA não reenvia um webhook já aceito: se o job falhar de vez, a mensagem se perde. Daí as tentativas. */
    public int $tries = 6;

    /** @var array<int, int> */
    public array $backoff = [2, 5, 10, 30];

    private const ACK_MAX_ATTEMPTS = 6;

    private const ACK_RETRY_SECONDS = 5;

    /** Janela do `timestamp` do WAHA em torno de `received_at`: as repetições atrasam uns 13 min no máximo. */
    private const STATUS_TS_MAX_AGE_MS = 86_400_000;

    private const STATUS_TS_MAX_AHEAD_MS = 300_000;

    public function __construct(public int $wahaEventId)
    {
        $this->onQueue('inbound');
    }

    public function handle(): void
    {
        $event = WahaEvent::find($this->wahaEventId);

        if ($event === null) {
            return;
        }

        if ($event->channel === null && ! $this->channelFor($event)) {
            // Uma sessão antiga ou de teste do WAHA manda evento sem parar: um aviso por sessão a cada hora basta para ver o problema.
            if (Cache::add('waha:sessao-sem-canal:'.$event->session, true, 3600)) {
                Log::warning('Evento do WAHA sem canal: descartado', ['waha_event_id' => $event->id, 'session' => $event->session]);
            }

            return;
        }

        match ($event->event) {
            'session.status' => $this->applyStatus($event),
            'message', 'message.any', 'message.waiting' => CallReplyEcho::matches($event) ? null : app(IngestMessage::class)($event),
            'message.ack' => $this->retryUnlessDone(app(ApplyAck::class)($event), $event, 'Ack descartado: mensagem nunca apareceu'),
            'message.reaction' => $this->retryUnlessDone(app(ApplyMessageChange::class)->reaction($event), $event, 'Reação descartada: mensagem nunca apareceu'),
            'message.edited' => $this->retryUnlessDone(app(ApplyMessageChange::class)->edited($event), $event, 'Edição descartada: mensagem nunca apareceu'),
            'message.revoked' => $this->retryUnlessDone(app(ApplyMessageChange::class)->revoked($event), $event, 'Apagamento descartado: mensagem nunca apareceu'),
            default => null,
        };
    }

    /** O canal pode ter sido criado depois da chegada do webhook: tenta de novo pela sessão e grava no evento. */
    private function channelFor(WahaEvent $event): bool
    {
        $id = $event->session === null ? null : Channel::query()->where('waha_session', $event->session)->value('id');

        if (! is_int($id)) {
            return false;
        }

        $event->update(['channel_id' => $id]);
        $event->unsetRelation('channel');

        return true;
    }

    /** Ack, reação, edição e apagamento podem chegar antes da mensagem ser gravada: tenta de novo e, esgotadas as tentativas, descarta. */
    private function retryUnlessDone(bool $done, WahaEvent $event, string $discardMessage): void
    {
        if ($done) {
            return;
        }

        if ($this->attempts() >= self::ACK_MAX_ATTEMPTS) {
            Log::warning($discardMessage, ['event' => $event->waha_event_id]);

            return;
        }

        $this->release(self::ACK_RETRY_SECONDS);
    }

    /** `timestamp` do WAHA como chave de ordem, ou null se ausente ou fora da janela. */
    private function statusTimestamp(WahaEvent $event): ?int
    {
        $at = data_get($event->payload, 'timestamp');

        if (! is_int($at)) {
            return null;
        }

        // Relógio adiantado ou unidade errada no `timestamp` deixaria o canal surdo a status verdadeiros: fora da janela, é como ausente.
        $receivedMs = $event->received_at->getTimestampMs();

        return $at >= $receivedMs - self::STATUS_TS_MAX_AGE_MS && $at <= $receivedMs + self::STATUS_TS_MAX_AHEAD_MS ? $at : null;
    }

    private function applyStatus(WahaEvent $event): void
    {
        $raw = data_get($event->payload, 'payload.status');

        $status = is_string($raw) ? ChannelStatus::tryFrom($raw) : null;

        if ($status === null) {
            return;
        }

        $channel = $event->channel;

        if ($channel === null) {
            return;
        }

        // Canal desligado de propósito que reaparece no WAHA (reinício religou a sessão): apaga de novo; falha do WAHA refaz o job.
        // Relê o `active`: o dono pode ter reativado o canal depois que o job o carregou.
        $channel->refresh();

        $at = $this->statusTimestamp($event);

        // O WAHA repete o webhook com atraso aleatório: um status gerado antes do último aplicado já é passado.
        if ($at !== null && $at < ($channel->status_event_ms ?? 0)) {
            return;
        }

        if (! $channel->active && $status !== ChannelStatus::STOPPED) {
            (new WahaClient($channel))->deleteSession();

            return;
        }

        $channel->status = $status;
        $channel->last_event_at = $event->received_at;

        $channel->status_event_ms = $at ?? $channel->status_event_ms;

        $channel->save();

        $me = data_get($event->payload, 'me.id');
        app(ChannelPhone::class)->sync($channel, is_string($me) ? $me : null);
    }
}
