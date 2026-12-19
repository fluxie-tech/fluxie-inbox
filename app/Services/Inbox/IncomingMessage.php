<?php

namespace App\Services\Inbox;

use App\Models\Message;
use App\Models\WahaEvent;
use App\Services\Waha\WahaChat;
use App\Support\BoundedInt;
use App\Support\WaMessageId;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

use function array_filter;
use function array_flip;
use function array_intersect_key;
use function array_keys;
use function explode;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function trim;

/**
 * Uma mensagem do WAHA já lida e validada: só existe quando há o que gravar.
 */
final readonly class IncomingMessage
{
    /**
     * DTO imutável: cada parâmetro é um dado da mensagem que chegou, sem lógica que justifique agrupar.
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     */
    public function __construct(
        public string $waId,
        public bool $fromMe,
        public string $peer,
        public string $type,
        public string $body,
        public CarbonImmutable $sentAt,
        public ?string $alternateJid,
        public ?string $pushName,
        public ?IncomingMedia $media = null,
        public ?int $ack = null,
        /** @var array{wa_id: string, snapshot: array{author: string, type: string, excerpt: string}}|null */
        public ?array $quote = null,
    ) {}

    /**
     * As colunas da citação desta mensagem, vazias quando ela não responde a nenhuma.
     *
     * @return array<string, mixed>
     */
    public function quoteColumns(): array
    {
        return $this->quote === null ? [] : ['quoted_wa_message_id' => $this->quote['wa_id'], 'quoted_snapshot' => $this->quote['snapshot']];
    }

    /**
     * `null` quando o evento deve ser ignorado (sem id, eco de entrada, grupo, broadcast ou sem conteúdo).
     */
    public static function fromEvent(WahaEvent $event): ?self
    {
        $data = self::relevantPayload($event);

        if ($data === null) {
            return null;
        }

        $peer = self::peer($data, $event);

        if ($peer === null) {
            return null;
        }

        $content = self::content($data, $event);

        if ($content === null) {
            return null;
        }

        $fromMe = (bool) ($data['fromMe'] ?? false);

        return new self(
            waId: WaMessageId::key($data['id']),
            fromMe: $fromMe,
            peer: $peer,
            type: $content['type'],
            body: $content['body'],
            sentAt: self::sentAt($data['timestamp'] ?? null, $event->received_at),
            alternateJid: self::string(data_get($data, '_data.Info.'.($fromMe ? 'RecipientAlt' : 'SenderAlt'))),
            pushName: $fromMe ? null : self::string(data_get($data, '_data.Info.PushName') ?? $data['notifyName'] ?? null),
            media: $content['media'],
            ack: BoundedInt::from($data['ack'] ?? null, -1, 127),
            quote: Quote::fromPayload($data, $event->channel),
        );
    }

    /**
     * O payload, desde que tenha id e seja o evento certo para a mensagem.
     *
     * @return array{id: string, ...}|null
     */
    private static function relevantPayload(WahaEvent $event): ?array
    {
        $data = $event->payload['payload'] ?? null;

        if (! is_array($data) || ! is_string($data['id'] ?? null) || $data['id'] === '') {
            return null;
        }

        // Reação, edição e apagamento têm tratador próprio (`ApplyMessageChange`); como mensagem viram uma bolha solta ou duplicada.
        if (($data['type'] ?? null) === 'reaction' || array_filter(array_intersect_key($data, array_flip(['reaction', 'editedMessageId', 'revokedMessageId']))) !== []) {
            return null;
        }

        // O WhatsApp manda a mídia em HD como uma segunda mensagem (filha, tipo 5 vídeo e 10 foto); a bolha é a da versão normal.
        if (ProtoMedia::isHdChild($data)) {
            return null;
        }

        // `message.any` repete as recebidas, mas há mensagens (documento com legenda) que só chegam por ele; o id repetido é
        // descartado na ingestão, então aceitar os dois eventos não duplica.
        return $data;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function peer(array $data, WahaEvent $event): ?string
    {
        $peer = ($data['fromMe'] ?? false) ? WahaChat::sentTo($data) : ($data['from'] ?? null);

        if (is_string($peer) && ! WahaChat::isIgnored($peer)) {
            return $peer;
        }

        Log::info('Mensagem do WAHA ignorada (grupo ou broadcast)', ['peer' => $peer, 'event' => $event->waha_event_id]);

        return null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array{type: string, body: string, media: ?IncomingMedia}|null
     */
    private static function content(array $data, WahaEvent $event): ?array
    {
        $hasMedia = (bool) ($data['hasMedia'] ?? false);
        $special = SpecialContent::classify($data, $hasMedia);

        if ($special !== null) {
            return $special;
        }

        // Em mídia, o `body` do WAHA é a legenda.
        $body = is_string($data['body'] ?? null) ? $data['body'] : '';
        $type = self::typeFor($data, $hasMedia, $body);

        if ($type !== null) {
            return ['type' => $type, 'body' => $body, 'media' => $type === 'media' ? self::media($data) : null];
        }

        // Warning (e não info) porque o beta roda com LOG_LEVEL=warning e é aqui que se descobre um tipo novo de evento.
        Log::warning('Mensagem do WAHA sem conteúdo ignorada', [
            'id' => $data['id'] ?? null,
            'event' => $event->waha_event_id,
            'type' => $data['type'] ?? null,
            'campos' => array_keys($data),
            'campos_data' => array_keys(is_array($data['_data'] ?? null) ? $data['_data'] : []),
        ]);

        return null;
    }

    /**
     * Só o nome do arquivo no WAHA vira referência; a `url` do GOWS costuma ser um CDN cifrado (`.enc`) ou um endereço
     * interno do container, e nunca é usada. Nome com barra ou `..` é descartado: a rota de mídia o repassaria ao WAHA.
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function media(array $data): IncomingMedia
    {
        $filename = self::string(data_get($data, 'media.filename'));
        $displayName = $filename ?? self::documentNameFromProto($data);
        $mime = self::string(data_get($data, 'media.mimetype'));
        $size = data_get($data, 'media.size');
        [$width, $height] = ProtoMedia::dimensions(data_get($data, '_data.Message'));
        [$waveform, $seconds] = ProtoAudio::read(data_get($data, '_data.Message'));

        return new IncomingMedia(
            ref: IncomingMedia::safeRef($filename),
            mime: $mime === null ? null : trim(explode(';', $mime)[0]),
            size: is_int($size) && $size >= 0 ? $size : ProtoMedia::fileLength(data_get($data, '_data.Message')),
            name: $displayName === null || trim($displayName) === '' ? null : Str::limit(trim($displayName), 255, ''),
            width: $width,
            height: $height,
            waveform: $waveform,
            seconds: $seconds,
        );
    }

    /**
     * O GOWS nem sempre preenche `media.filename` em documento; o nome original está no proto da mensagem (a chave
     * varia entre camelCase e PascalCase, e o documento com legenda vem embrulhado).
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function documentNameFromProto(array $data): ?string
    {
        foreach (['documentMessage.fileName', 'DocumentMessage.FileName', 'documentWithCaptionMessage.message.documentMessage.fileName', 'DocumentWithCaptionMessage.Message.DocumentMessage.FileName'] as $path) {
            $name = data_get($data, '_data.Message.'.$path);

            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return null;
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * Tipo da mensagem, ou null quando não há nada para mostrar (sem texto, sem mídia e sem tipo não textual).
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function typeFor(array $data, bool $hasMedia, string $body): ?string
    {
        if ($hasMedia) {
            return 'media';
        }

        if ($body !== '') {
            return 'text';
        }

        $type = $data['type'] ?? null;

        return is_string($type) && ! in_array($type, ['', 'chat', 'text'], true) ? $type : null;
    }

    private static function sentAt(mixed $timestamp, CarbonImmutable $fallback): CarbonImmutable
    {
        // Timestamp ausente, zero ou negativo não é data de verdade: usa o horário de recebimento.
        $seconds = BoundedInt::from($timestamp, 1, 253402300799);

        return $seconds !== null
            ? CarbonImmutable::createFromTimestampUTC($seconds)
            : $fallback;
    }
}
