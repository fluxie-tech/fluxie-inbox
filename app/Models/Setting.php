<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\SettingsMemo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

use function is_scalar;
use function json_decode;
use function json_encode;

/**
 * @property int $id
 * @property string $key
 * @property string|null $value
 * @property string $type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'value', 'type'])]
class Setting extends Model
{
    public static function put(string $key, mixed $value, string $type = 'string'): void
    {
        $stored = json_encode($value);

        if ($type === 'secret') {
            $plain = is_scalar($value) ? $value : $stored;
            $stored = Crypt::encryptString("{$plain}");
        }

        static::updateOrCreate(['key' => $key], ['value' => $stored, 'type' => $type]);
        app(SettingsMemo::class)->forget($key);
    }

    /** Apaga as chaves: a leitura seguinte volta ao padrão. */
    public static function forget(string ...$keys): void
    {
        static::query()->whereIn('key', $keys)->delete();
        app(SettingsMemo::class)->forget(...$keys);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = app(SettingsMemo::class)->remember($key, fn (): ?self => static::query()->where('key', $key)->first());

        if ($setting === null) {
            return $default;
        }

        if ($setting->type === 'secret') {
            return $setting->value === null ? null : Crypt::decryptString($setting->value);
        }

        return json_decode((string) $setting->value, true);
    }
}
