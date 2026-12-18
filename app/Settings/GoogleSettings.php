<?php

namespace App\Settings;

use App\Models\Setting;

use function is_string;

/** Ajustes do Google Contatos em `settings` (`google.*`): o cadastro automático e a última conta conectada. */
final class GoogleSettings
{
    public static function autoCreate(): bool
    {
        return Setting::get('google.auto_create', false) === true;
    }

    public static function setAutoCreate(bool $on): void
    {
        Setting::put('google.auto_create', $on);
    }

    public static function lastAccountEmail(): ?string
    {
        $value = Setting::get('google.last_account_email');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function rememberAccount(string $email): void
    {
        Setting::put('google.last_account_email', $email);
    }
}
