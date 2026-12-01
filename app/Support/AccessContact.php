<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Database\Eloquent\Builder;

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

        $first = preg_split('/[\s\x{00A0}]+/u', (string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $name))[0] ?? '';

        return $first === '' ? null : $first;
    }

    /** @return Builder<User> */
    private static function admins(): Builder
    {
        return User::query()->where('active', true)->where('role', UserRole::ADMIN->value);
    }
}
