<?php

namespace App\Services\Inbox;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Models\Message;
use App\Models\User;
use App\Policies\MessagePolicy;
use App\Support\PhoneFormat;
use Carbon\CarbonInterface;

use function array_flip;
use function array_intersect_key;
use function array_map;
use function in_array;
use function str_starts_with;

/**
 * O que a bolha precisa para se desenhar, calculado uma vez por mensagem fora do Blade. Propriedades não promovidas: o
 * construtor promovido passaria de 10 parâmetros (PHPMD). `$replies` é "o leitor pode responder ao ticket", calculado uma vez
 * por conversa (`TranscriptTimeline`); `$readonly` é o Histórico.
 */
final readonly class MessageView
{
    public bool $out;

    public bool $outside;

    /** @var array{0: string, 1: string, 2: string} rótulo, símbolo, classe */
    public array $tick;

    public bool $sticker;

    /**
     * Qual ramo de `media.blade.php` a bolha usa: `none`, `view_once`, `location`, `contact`, `expired` (sem arquivo e já
     * apagado), `pending` (sem arquivo), `webp` (figurinha), `image`, `audio`, `video` ou `document`.
     */
    public string $mediaKind;

    /** `pill`, `inline`, `overlay`, `audio`, `card` ou `below`: onde a hora e os tiques ficam na bolha. */
    public string $timeMode;

    /** Texto que se copia e se leva para as notas (localização e contato não têm). */
    public bool $hasText;

    public bool $hasMenu;

    public bool $menuOverMedia;

    public bool $tail;

    public bool $canReact;

    public bool $canEdit;

    public bool $canRevoke;

    /** `ResendTicketMessage::SAFE`, `CONFIRM` ou `NONE`. Não depende de poder responder ao ticket. */
    public string $resend;

    /** @var list<array{name: string, initials: string, phones: list<string>, waId: ?string, known: bool}> um por contato do cartão; vazia fora de `contact` */
    public array $contacts;

    /** @param  array<string, true>  $knownWaIds  ids de chat já cadastrados (`SpecialContent::knownWaIds`), lidos uma vez por página */
    public function __construct(Message $message, bool $continues, ?User $viewer, bool $replies, bool $readonly, CarbonInterface $now, array $knownWaIds = [])
    {
        $on = ! $readonly && $replies;

        $this->out = $message->direction === MessageDirection::OUT;
        $this->outside = $message->origin === MessageOrigin::FORA_DO_PAINEL;
        $this->tick = self::tick($message->delivery_status);
        $this->sticker = self::sticker($message);
        $this->mediaKind = self::mediaKind($message);
        $this->contacts = $this->mediaKind === 'contact' ? self::contacts($message->body, $knownWaIds) : [];
        $this->timeMode = self::timeMode($message, $this->sticker, $this->mediaKind);
        $this->hasText = $message->body !== '' && ! in_array($message->type, ['location', 'contact'], true);
        $this->hasMenu = $on && $message->revoked_at === null;
        $this->menuOverMedia = self::menuOverMedia($message, $this->outside, $this->mediaKind);
        $this->tail = ! $continues && ! $this->outside && ! $this->sticker;
        $this->canReact = MessagePolicy::reactable($message, $on);
        $this->canEdit = $viewer !== null && MessagePolicy::editable($viewer, $message, $on, $now)->allowed();
        $this->canRevoke = $viewer !== null && MessagePolicy::revocable($viewer, $message, $on, $now)->allowed();
        $this->resend = self::resend($message, $this->out, $viewer, $readonly);
    }

    /**
     * Um cartão por contato; sem telefone (`waId` nulo) não há botões. "Conhecido" vale se algum dos ids (com ou sem o nono dígito) está cadastrado.
     *
     * @param  array<string, true>  $knownWaIds
     * @return list<array{name: string, initials: string, phones: list<string>, waId: ?string, known: bool}>
     */
    private static function contacts(string $body, array $knownWaIds): array
    {
        return array_map(function (array $contact) use ($knownWaIds): array {
            $waId = PhoneFormat::toWaId($contact['phones'][0] ?? '');

            return $contact + [
                'waId' => $waId,
                'known' => $waId !== null && array_intersect_key(array_flip(PhoneFormat::variants($waId)), $knownWaIds) !== [],
            ];
        }, SpecialContent::contacts($body));
    }

    /** @return array{0: string, 1: string, 2: string} */
    private static function tick(?DeliveryStatus $status): array
    {
        return match ($status) {
            DeliveryStatus::FAILED => ['Falhou', 'falhou ao enviar', 'text-danger'],
            DeliveryStatus::READ => ['Lida', '✓✓', 'text-read'],
            DeliveryStatus::DELIVERED => ['Entregue', '✓✓', ''],
            DeliveryStatus::SENT => ['Enviada', '✓', ''],
            DeliveryStatus::QUEUED => ['Aguardando conexão', '⏳', 'text-warn'],
            default => ['Enviando', '…', ''],
        };
    }

    /** Mesma ordem de decisão do `media.blade.php`: tipo especial primeiro, depois o arquivo, depois o mime. */
    private static function mediaKind(Message $message): string
    {
        if (in_array($message->type, ['view_once', 'location', 'contact'], true)) {
            return $message->type;
        }

        if (! $message->hasMedia()) {
            return 'none';
        }

        if ($message->media_ref === null && $message->media_path === null) {
            return $message->media_purged_at !== null ? 'expired' : 'pending';
        }

        $mime = (string) $message->media_mime;

        return match (true) {
            $mime === 'image/webp' => 'webp',
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'audio/') => 'audio',
            str_starts_with($mime, 'video/') => 'video',
            default => 'document',
        };
    }

    /**
     * Figurinha simples (cliente ou equipe, com o nome do atendente em cima quando abre o grupo) fica sem bolha, com a hora
     * numa pílula embaixo; com citação, apagada, legenda, falha ou fila (o aviso e o Reenviar moram na bolha), bot ou celular
     * ela volta para a bolha.
     */
    private static function sticker(Message $message): bool
    {
        return $message->media_mime === 'image/webp' && ($message->media_ref !== null || $message->media_path !== null)
            && ! $message->quoted_snapshot && ! $message->revoked_at && $message->body === ''
            && ! in_array($message->delivery_status, [DeliveryStatus::FAILED, DeliveryStatus::QUEUED], true)
            && ! in_array($message->origin, [MessageOrigin::FORA_DO_PAINEL, MessageOrigin::BOT], true);
    }

    /** Hora e tiques sempre no canto inferior direito: no fim do texto, sobre foto/vídeo sem legenda, na linha do áudio, no cartão, em pílula ou na base. */
    private static function timeMode(Message $message, bool $sticker, string $kind): string
    {
        return match (true) {
            $sticker => 'pill',
            $message->body !== '' && ! in_array($kind, ['location', 'contact', 'view_once'], true) => 'inline',
            in_array($kind, ['image', 'video'], true) && $message->body === '' => 'overlay',
            $kind === 'audio' => 'audio',
            $kind === 'document' => 'card',
            default => 'below',
        };
    }

    /** Degradê só funciona sobre texto; com citação ou mídia no topo da bolha (sem rótulo antes) o botão vira um círculo flutuante. */
    private static function menuOverMedia(Message $message, bool $outside, string $kind): bool
    {
        return $message->origin !== MessageOrigin::BOT && ! $outside
            && ($message->quoted_snapshot || $kind !== 'none');
    }

    /** `kind` só devolve algo diferente de `none` para mensagem que falhou: poupa o cálculo nas demais (até 200 por render). */
    private static function resend(Message $message, bool $out, ?User $viewer, bool $readonly): string
    {
        return $out && ! $readonly && $viewer !== null && $message->delivery_status === DeliveryStatus::FAILED
            ? app(ResendTicketMessage::class)->kind($message, $viewer)
            : ResendTicketMessage::NONE;
    }
}
