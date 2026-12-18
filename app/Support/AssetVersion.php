<?php

namespace App\Support;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\Vite;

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

        return substr(sha1($hash.'|'.InstalledVersions::getPrettyVersion('livewire/livewire').'|'.InstalledVersions::getPrettyVersion('livewire/flux')), 0, 12);
    }
}
