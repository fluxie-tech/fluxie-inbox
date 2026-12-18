<?php

namespace App\Models;

use App\Enums\QueueDensity;
use App\Enums\QueueSort;
use App\Enums\UserRole;
use App\Services\Media\AvatarStorage;
use App\Support\AlertSettings;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

use function in_array;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property UserRole $role
 * @property bool $active
 * @property bool $can_transfer
 * @property int|null $max_tickets
 * @property bool $sign_messages sem uso desde que a assinatura ficou sempre ativa (a coluna fica, sem migração destrutiva)
 * @property array<string, mixed>|null $alert_settings
 * @property QueueDensity $queue_density
 * @property QueueSort $queue_sort
 * @property bool $keyboard_shortcuts
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $avatar_path
 * @property string|null $avatar_version
 */
#[Fillable(['name', 'email', 'password', 'role', 'active'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** @var array<string, mixed> */
    protected $attributes = ['queue_density' => QueueDensity::CONFORTAVEL->value, 'queue_sort' => QueueSort::URGENTE->value, 'keyboard_shortcuts' => true];

    public function avatarUrl(): ?string
    {
        return $this->avatar_path === null ? null : route('avatar', [$this->getTable(), $this->getKey(), 'v' => $this->avatar_version]);
    }

    /** Foto no disco de mídia: grava o objeto novo, aponta as colunas para ele e só então apaga o antigo. */
    public function setAvatar(string $webp): void
    {
        $storage = app(AvatarStorage::class);
        $old = $this->avatar_path;
        $stored = $storage->store('avatars/users', $webp);

        $this->forceFill(['avatar_path' => $stored['path'], 'avatar_version' => $stored['version']])->save();
        $storage->delete($old);
    }

    public function clearAvatar(): void
    {
        $old = $this->avatar_path;

        $this->forceFill(['avatar_path' => null, 'avatar_version' => null])->save();
        app(AvatarStorage::class)->delete($old);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'active' => 'boolean',
            'can_transfer' => 'boolean',
            'max_tickets' => 'integer',
            'sign_messages' => 'boolean',
            'alert_settings' => 'array',
            'queue_density' => QueueDensity::class,
            'queue_sort' => QueueSort::class,
            'keyboard_shortcuts' => 'boolean',
        ];
    }

    /** Alertas em tempo real vão para o canal privado que a tela já escuta (`routes/channels.php`). */
    public function receivesBroadcastNotificationsOn(): string
    {
        return 'users.'.$this->id;
    }

    /** Cala o som do alerta crítico por 15 min ou 1 h; qualquer outro prazo é recusado. O aviso no sino não depende disto. */
    public function muteCriticalFor(int $minutes): bool
    {
        if (! in_array($minutes, [15, 60], true)) {
            return false;
        }

        $settings = $this->alertSettings()->toArray();
        $settings['mute_critical_until'] = now()->addMinutes($minutes)->utc()->toIso8601String();
        $this->forceFill(['alert_settings' => $settings])->save();

        return true;
    }

    public function alertSettings(): AlertSettings
    {
        return AlertSettings::fromArray($this->alert_settings);
    }

    /**
     * @return BelongsToMany<Sector, $this>
     */
    public function sectors(): BelongsToMany
    {
        return $this->belongsToMany(Sector::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::ADMIN;
    }

    /** Admin ativo que é o único: desativá-lo ou rebaixá-lo trancaria a administração do sistema. */
    public function isLastActiveAdmin(): bool
    {
        return $this->isAdmin()
            && $this->active
            && ! static::query()->where('role', UserRole::ADMIN->value)->where('active', true)->whereKeyNot($this->id)->exists();
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_user_id');
    }

    public function canSeeAllSectors(): bool
    {
        return $this->role !== UserRole::ATENDENTE;
    }

    /** Grava a ordem da Fila; valor que não é uma das ordens é ignorado. */
    public function chooseQueueSort(string $sort): void
    {
        $chosen = QueueSort::tryFrom($sort);

        if ($chosen !== null) {
            $this->forceFill(['queue_sort' => $chosen])->save();
        }
    }

    /** Fila no modo Compacto (escolha do usuário no menu dele). */
    public function prefersCompactQueue(): bool
    {
        return $this->queue_density === QueueDensity::COMPACTO;
    }

    /**
     * Pode atender tickets desse setor: ticket sem setor é de todos; supervisor e admin atendem qualquer um.
     */
    public function canHandleSector(?int $sectorId): bool
    {
        return $sectorId === null || $this->canSeeAllSectors() || $this->sectors()->whereKey($sectorId)->exists();
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
