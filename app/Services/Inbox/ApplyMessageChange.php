<?php

namespace App\Services\Inbox;

use App\Enums\MessageDirection;
use App\Events\MessageStatusChanged;
use App\Events\TicketUpdated;
use App\Models\Message;
use App\Models\MessageEdit;
use App\Models\MessageReaction;
use App\Models\WahaEvent;
use App\Services\Waha\WahaChat;
use App\Support\WaMessageId;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function is_array;
use function is_numeric;
use function is_string;

/**
 * Aplica em uma mensagem que já existe uma reação, uma edição ou um apagamento (`message.reaction`, `message.edited`,
 * `message.revoked`). Devolve `false` quando a mensagem de destino ainda não foi gravada (o job tenta de novo, como no ack)
 * e `true` nos demais casos, inclusive payload sem o que precisamos. Só a reação do atendente a uma mensagem do cliente mexe no ticket (conta como resposta no SLA).
 */
class ApplyMessageChange
{
    public function reaction(WahaEvent $event): bool
    {
        $data = $this->payload($event);

        if ($this->inIgnoredChat($data)) {
            return true;
        }

        $messageId = data_get($data, 'reaction.messageId');
        $text = data_get($data, 'reaction.text');

        if (! is_string($messageId) || ! is_string($text)) {
            return true;
        }

        $target = $this->find($event, $messageId);

        if ($target === null) {
            return false;
        }

        $by = ($data['fromMe'] ?? false) ? 'me' : 'contact';

        if ($text === '') {
            MessageReaction::query()->where('message_id', $target->id)->where('by', $by)->delete();
            MessageStatusChanged::dispatch($target);

            return true;
        }

        $at = $this->time($data['timestamp'] ?? null);
        MessageReaction::query()->upsert(
            [['message_id' => $target->id, 'by' => $by, 'emoji' => Str::limit($text, 32, ''), 'reacted_at' => $at, 'created_at' => $at, 'updated_at' => $at]],
            ['message_id', 'by'],
            ['emoji', 'reacted_at', 'updated_at'],
        );

        MessageStatusChanged::dispatch($target);

        $this->countAsReply($target, $by, $data['timestamp'] ?? null, $at);

        return true;
    }

    public function edited(WahaEvent $event): bool
    {
        $data = $this->payload($event);

        if ($this->inIgnoredChat($data)) {
            return true;
        }

        $messageId = $data['editedMessageId'] ?? null;
        $body = $data['body'] ?? null;

        if (! is_string($messageId) || ! is_string($body)) {
            return true;
        }

        $actionId = is_string($data['id'] ?? null) ? WaMessageId::key($data['id']) : null;
        $changed = $this->applyEdit($event, $messageId, $body, $actionId);

        if ($changed === null) {
            return false;
        }

        if ($changed !== false) {
            MessageStatusChanged::dispatch($changed);
        }

        return true;
    }

    /**
     * Trava a linha: o mesmo evento repetido pelo WAHA (mesmo tarde, depois de outras edições) não vale duas vezes.
     * Devolve null (mensagem ainda não gravada), false (nada mudou) ou a mensagem já alterada.
     */
    private function applyEdit(WahaEvent $event, string $waId, string $body, ?string $actionId): Message|false|null
    {
        $channelId = $event->channel_id;

        if ($channelId === null) {
            return null;
        }

        return DB::transaction(function () use ($channelId, $waId, $body, $actionId): Message|false|null {
            $locked = Message::query()->waMessage($channelId, WaMessageId::key($waId))->lockForUpdate()->first();

            if ($locked === null) {
                return null;
            }

            if ($locked->body === $body || ($actionId !== null && MessageEdit::query()->where('action_id', $actionId)->exists())) {
                return false;
            }

            $now = now();
            MessageEdit::query()->create(['message_id' => $locked->id, 'previous_body' => $locked->body, 'edited_at' => $now, 'action_id' => $actionId]);
            $locked->update(['body' => $body, 'edited_at' => $now]);

            return $locked;
        });
    }

    public function revoked(WahaEvent $event): bool
    {
        $data = $this->payload($event);

        if ($this->inIgnoredChat($data)) {
            return true;
        }

        $messageId = $data['revokedMessageId'] ?? null;

        if (! is_string($messageId)) {
            return true;
        }

        $target = $this->find($event, $messageId);

        if ($target === null) {
            return false;
        }

        $target->revoked_at ??= now();
        $target->save();
        MessageStatusChanged::dispatch($target);

        return true;
    }

    /** Reação do atendente a mensagem do cliente é resposta. Só com `timestamp` no evento: sem ele o instante cairia em `now()` e uma reentrega tardia fecharia a espera. */
    private function countAsReply(Message $target, string $by, mixed $timestamp, CarbonImmutable $at): void
    {
        if ($by !== 'me' || $target->direction !== MessageDirection::IN || ! is_numeric($timestamp) || (int) $timestamp <= 0) {
            return;
        }

        $ticket = $target->ticket()->first();

        if ($ticket !== null && ! $ticket->isClosed()) {
            $ticket->recordOutbound($at);
            TicketUpdated::dispatch($ticket);
        }
    }

    /**
     * Grupos não são ingeridos, então o destino nunca existiria e o evento ficaria voltando para a fila à toa.
     *
     * @param  array<mixed>  $data
     */
    private function inIgnoredChat(array $data): bool
    {
        foreach (['from', 'to', 'after.from', 'after.to', 'reaction.messageId'] as $path) {
            $value = data_get($data, $path);

            if (is_string($value) && WahaChat::isIgnored($value)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<mixed> */
    private function payload(WahaEvent $event): array
    {
        $data = $event->payload['payload'] ?? null;

        return is_array($data) ? $data : [];
    }

    private function find(WahaEvent $event, string $waId): ?Message
    {
        return $event->channel_id === null ? null : Message::query()->waMessage($event->channel_id, WaMessageId::key($waId))->first();
    }

    private function time(mixed $timestamp): CarbonImmutable
    {
        return is_numeric($timestamp) && (int) $timestamp > 0 ? CarbonImmutable::createFromTimestampUTC((int) $timestamp) : CarbonImmutable::now();
    }
}
