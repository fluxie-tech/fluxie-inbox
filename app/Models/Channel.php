<?php

namespace App\Models;

use App\Enums\ChannelKind;
use App\Enums\ChannelStatus;
use App\Observers\ChannelObserver;
use App\Support\PhoneFormat;
use Carbon\CarbonImmutable;
use Database\Factories\ChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

use function preg_replace;

/**
 * @property int $id
 * @property string $name
 * @property string $waha_session
 * @property string|null $phone
 * @property string|null $previous_phone
 * @property CarbonImmutable|null $phone_changed_at
 * @property ChannelKind $kind
 * @property ChannelStatus $status
 * @property CarbonImmutable|null $last_event_at
 * @property int|null $status_event_ms
 * @property int $backfill_days
 * @property CarbonImmutable|null $backfill_last_run_at
 * @property bool $active
 * @property CarbonImmutable|null $down_since
 * @property CarbonImmutable|null $down_alerted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'name',
    'waha_session',
    'phone',
    'previous_phone',
    'phone_changed_at',
    'status',
    'last_event_at',
    'backfill_days',
    'backfill_last_run_at',
    'down_since',
    'down_alerted_at',
    'active',
    'workflow_id',
    'kind',
])]
#[ObservedBy(ChannelObserver::class)]
class Channel extends Model
{
    /** @use HasFactory<ChannelFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ChannelKind::class,
            'status' => ChannelStatus::class,
            'last_event_at' => 'datetime',
            'phone_changed_at' => 'datetime',
            'backfill_last_run_at' => 'datetime',
            'down_since' => 'datetime',
            'down_alerted_at' => 'datetime',
            'backfill_days' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** O número como o resto do app mostra, ou `null` enquanto o WAHA não o informou. */
    /** @return BelongsTo<Workflow, $this> */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** Com 2 ou mais canais ativos, o cabeçalho e os cartões mostram o número do canal (Inbox e Histórico). */
    public static function showsNumberInHeader(): bool
    {
        // Uma vez por requisição: a Fila e a conversa perguntam na mesma. O valor vale só durante a requisição; um canal alterado
        // nela deixaria o valor velho, por isso os testes que simulam outra requisição chamam `Once::flush()`.
        return once(fn (): bool => static::query()->where('active', true)->count() >= 2);
    }

    public function phoneLabel(): ?string
    {
        return $this->phone === null ? null : PhoneFormat::display($this->phone);
    }

    /**
     * Canais ativos cuja queda já vale para a tela: anunciada, ou que nunca estiveram conectados (sem `down_since`).
     * Durante a tolerância de uma oscilação o canal fica de fora.
     *
     * @param  Builder<Channel>  $query
     */
    protected function scopeConfirmedDown(Builder $query): void
    {
        $query->where('active', true)
            ->where('status', '<>', ChannelStatus::WORKING->value)
            ->where(fn (Builder $q) => $q->whereNotNull('down_alerted_at')->orWhereNull('down_since'));
    }

    public function isConnected(): bool
    {
        return $this->status === ChannelStatus::WORKING;
    }

    public function normalizeChatId(string $phone): string
    {
        return preg_replace('/\D/', '', $phone).'@c.us';
    }
}
