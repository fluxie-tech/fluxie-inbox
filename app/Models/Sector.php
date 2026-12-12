<?php

namespace App\Models;

use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use Database\Factories\SectorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property int $menu_order
 * @property SectorStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'menu_order', 'status'])]
class Sector extends Model
{
    /** @use HasFactory<SectorFactory> */
    use HasFactory;

    /** Apagar não remove a linha: o ticket antigo continua mostrando o nome do setor (ver `DeleteSector`). */
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SectorStatus::class,
        ];
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** Ticket ainda não encerrado neste setor (impede apagar e desativar). */
    public function hasOpenTickets(): bool
    {
        return $this->openTicketsCount() > 0;
    }

    public function openTicketsCount(): int
    {
        return Ticket::query()->where('sector_id', $this->id)->where('status', '<>', TicketStatus::ENCERRADO->value)->count();
    }

    /**
     * Relê o setor com trava de leitura (`FOR SHARE`) para gravar um ticket nele: o `DeleteSector` o trava para escrita, então
     * ou ele espera esta transação ou esta vê o setor já apagado. Nulo se sumiu ou deixou de receber tickets. Só dentro de transação.
     */
    public static function lockForReceiving(int $id): ?self
    {
        $sector = static::query()->whereKey($id)->sharedLock()->first();

        return $sector !== null && $sector->status->receivesTickets() ? $sector : null;
    }

    /**
     * @param  Builder<Sector>  $query
     */
    public function scopeVisibleInMenu(Builder $query): void
    {
        $query->where('status', SectorStatus::ATIVO);
    }

    /**
     * @param  Builder<Sector>  $query
     */
    public function scopeReceivingTickets(Builder $query): void
    {
        $query->whereIn('status', SectorStatus::receiving());
    }
}
