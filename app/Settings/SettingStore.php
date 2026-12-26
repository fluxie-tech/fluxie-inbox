<?php

declare(strict_types=1);

namespace App\Settings;

use App\Models\Setting;
use App\Support\SettingsMemo;
use Illuminate\Support\Facades\Crypt;

use function is_scalar;
use function json_decode;
use function json_encode;

/** Lê, grava e apaga os ajustes da tabela `settings`. Fica fora do modelo, que só descreve a linha. */
final class SettingStore
{
    public static function put(string $key, mixed $value, string $type = 'string'): void
    {
        $stored = json_encode($value);

        if ($type === 'secret') {
            $plain = is_scalar($value) ? $value : $stored;
            $stored = Crypt::encryptString((string) $plain);
        }

        Setting::updateOrCreate(['key' => $key], ['value' => $stored, 'type' => $type]);
        app(SettingsMemo::class)->forget($key);
    }

    /** Apaga as chaves: a leitura seguinte volta ao padrão. */
    public static function forget(string ...$keys): void
    {
        Setting::query()->whereIn('key', $keys)->delete();
        app(SettingsMemo::class)->forget(...$keys);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = app(SettingsMemo::class)->remember($key, fn (): ?Setting => Setting::query()->where('key', $key)->first());

        if ($setting === null) {
            return $default;
        }

        if ($setting->type === 'secret') {
            return $setting->value === null ? null : Crypt::decryptString($setting->value);
        }

        return json_decode((string) $setting->value, true);
    }
}
