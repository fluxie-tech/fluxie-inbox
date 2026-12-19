<?php

namespace App\Support;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\Vite;

use function implode;
use function sha1;
use function substr;

class AssetVersion
{
    /** Identifica o conjunto de assets servido; null sem build (dev com `npm run dev`, testes). */
    public static function current(): ?string
    {
        $hash = Vite::manifestHash();

        if ($hash === null) {
            return null;
        }

        return self::fingerprint($hash, InstalledVersions::getPrettyVersion('livewire/livewire'), InstalledVersions::getPrettyVersion('livewire/flux'));
    }

    /** Doze primeiros caracteres do SHA-1 das partes unidas por `|`. */
    public static function fingerprint(?string ...$parts): string
    {
        return substr(sha1(implode('|', $parts)), 0, 12);
    }
}
