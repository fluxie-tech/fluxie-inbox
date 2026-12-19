<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $shortcut
 * @property string $body
 * @property int|null $sector_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['shortcut', 'body', 'sector_id'])]
class QuickReply extends Model
{
    /**
     * As respostas que o usuário pode usar: as de todos os setores e as do(s) setor(es) dele; supervisor e admin veem todas.
     *
     * @param  Builder<QuickReply>  $query
     */
    protected function scopeForUser(Builder $query, User $user): void
    {
        if ($user->canSeeAllSectors()) {
            return;
        }

        $query->where(fn (Builder $query) => $query->whereNull('sector_id')->orWhereIn('sector_id', $user->sectors()->select('sectors.id')));
    }

    /**
     * @return BelongsTo<Sector, $this>
     */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }
}
