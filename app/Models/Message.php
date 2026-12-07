<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use Carbon\CarbonImmutable;
use Database\Factories\MessageFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mensagem de uma conversa. Só a entrega e o id do WhatsApp mudam depois de criada.
 *
 * @property int $id
 * @property int $ticket_id
 * @property int $channel_id
 * @property int $contact_id
 * @property string|null $wa_message_id
 * @property MessageDirection $direction
 * @property string $type
 * @property string $body
 * @property MessageOrigin $origin
 * @property int|null $author_user_id
 * @property CarbonImmutable $sent_at
 * @property DeliveryStatus|null $delivery_status
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $read_at
 * @property string|null $failure_reason
 * @property string|null $failure_code
 * @property bool $auto_reply resposta automática (fora do horário): não conta como mensagem nossa no encerramento automático
 * @property string|null $media_ref
 * @property string|null $media_mime
 * @property string|null $media_name
 * @property int|null $media_size
 * @property int|null $media_width medida do WhatsApp (foto, vídeo, figurinha), para reservar a caixa antes de a mídia carregar
 * @property int|null $media_height
 * @property list<int>|null $media_waveform onda do áudio (64 valores de 0 a 100) vinda do proto do WhatsApp
 * @property int|null $media_seconds duração do áudio, em segundos, vinda do proto
 * @property string|null $media_path
 * @property CarbonImmutable|null $media_purged_at
 * @property CarbonImmutable|null $edited_at
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $quoted_wa_message_id
 * @property array{author: string, type: string, excerpt: string}|null $quoted_snapshot
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") o acoplamento vem dos tipos do Eloquent (relações, builders, casts)
 */
#[Fillable([
    'ticket_id',
    'channel_id',
    'contact_id',
    'wa_message_id',
    'direction',
    'type',
    'body',
    'origin',
    'author_user_id',
    'sent_at',
    'delivery_status',
    'delivered_at',
    'read_at',
    'failure_reason',
    'failure_code',
    'auto_reply',
    'media_ref',
    'media_mime',
    'media_name',
    'media_size',
    'media_width',
    'media_height',
    'media_waveform',
    'media_seconds',
    'media_path',
    'media_purged_at',
    'edited_at',
    'revoked_at',
    'quoted_wa_message_id',
    'quoted_snapshot',
])]
class Message extends Model
{
    /**
     * O WAHA cita o id como `{fromMe}_{chat}_{id}` e o chat varia (`@c.us` ou `@lid`) entre o envio, o eco e o
     * ack. Só o trecho final identifica a mensagem; é ele que fica em `wa_message_id`.
     */
    public static function waKey(string $waId): string
    {
        return Str::afterLast($waId, '_');
    }

    /**
     * A mensagem do canal com esse id do WhatsApp (`$waKey` já passou por `waKey`).
     *
     * @param  Builder<Message>  $query
     */
    public function scopeWaMessage(Builder $query, int $channelId, string $waKey): void
    {
        $query->where('channel_id', $channelId)->where('wa_message_id', $waKey);
    }

    /** Janela em que o WhatsApp deixa editar uma mensagem enviada. */
    public const EDIT_WINDOW_MINUTES = 15;

    /** Janela em que o WhatsApp deixa apagar para todos (48 h). */
    public const REVOKE_WINDOW_HOURS = 48;

    /**
     * O id que o WAHA exige para reagir, editar e apagar: `{fromMe}_{chat}_{id}`. O chat é o do contato (`wa_id` ou `lid`).
     * Sem `wa_message_id` a mensagem ainda não saiu e não há como agir sobre ela.
     */
    public function fullWaId(): ?string
    {
        $chat = $this->chatId();

        if ($this->wa_message_id === null || $chat === null) {
            return null;
        }

        return ($this->direction === MessageDirection::OUT ? 'true' : 'false').'_'.$chat.'_'.$this->wa_message_id;
    }

    /** O chat da conversa no WAHA: o `wa_id` do contato ou, sem ele, o `lid`. */
    public function chatId(): ?string
    {
        $contact = $this->contact;

        return $contact === null ? null : ($contact->wa_id ?? (string) $contact->lid);
    }

    /** O disco onde ficam os anexos (`config/media.php`). */
    public static function mediaDisk(): Filesystem
    {
        return Storage::disk(config()->string('media.disk'));
    }

    public function hasMedia(): bool
    {
        return $this->type === 'media';
    }

    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'origin' => MessageOrigin::class,
            'delivery_status' => DeliveryStatus::class,
            'sent_at' => 'datetime',
            'auto_reply' => 'boolean',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'media_purged_at' => 'datetime',
            'media_waveform' => 'array',
            'edited_at' => 'datetime',
            'revoked_at' => 'datetime',
            'quoted_snapshot' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /**
     * @return HasMany<MessageReaction, $this>
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(MessageReaction::class);
    }

    /**
     * As versões anteriores, da mais antiga para a mais recente.
     *
     * @return HasMany<MessageEdit, $this>
     */
    public function edits(): HasMany
    {
        return $this->hasMany(MessageEdit::class)->orderBy('id');
    }
}
