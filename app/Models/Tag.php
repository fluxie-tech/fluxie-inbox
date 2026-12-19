<?php

namespace App\Models;

use App\Enums\TagColor;
use App\Enums\TagScope;
use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property TagScope $scope
 * @property TagColor $color
 */
#[Fillable(['name', 'scope', 'color'])]
class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['scope' => TagScope::class, 'color' => TagColor::class];
    }

    /** @param  Builder<Tag>  $query */
    protected function scopeOfContact(Builder $query): void
    {
        $query->where('scope', TagScope::CONTATO->value);
    }

    /** @param  Builder<Tag>  $query */
    protected function scopeOfTicket(Builder $query): void
    {
        $query->where('scope', TagScope::CONVERSA->value);
    }

    /** @return BelongsToMany<Contact, $this> */
    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'contact_tag');
    }

    /** @return BelongsToMany<Ticket, $this> */
    public function tickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'ticket_tag');
    }
}
