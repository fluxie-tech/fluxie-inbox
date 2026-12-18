<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Database\Eloquent\Builder;

use function preg_split;

/** Quem o login cita em "Fale com …": o admin escolhido na Empresa ou, na falta dele, o admin ativo mais antigo. */
final class AccessContact
{
    public static function user(): ?User
    {
        $id = CompanySettings::accessContactUserId();

        if ($id !== null) {
            $chosen = self::admins()->whereKey($id)->first();

            if ($chosen !== null) {
                return $chosen;
            }
        }

        return self::admins()->orderBy('created_at')->orderBy('id')->first();
    }

    public static function firstName(): ?string
    {
        $name = self::user()?->name;

        if ($name === null) {
            return null;
        }

        return preg_split('/[\s\x{00A0}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY)[0] ?? null;
    }

    /** @return Builder<User> */
    private static function admins(): Builder
    {
        return User::query()->where('active', true)->where('role', UserRole::ADMIN->value);
    }
}
