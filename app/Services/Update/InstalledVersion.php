<?php

namespace App\Services\Update;

use function is_string;

final class InstalledVersion
{
    public function current(): string
    {
        $env = config('fluxie.version');

        return is_string($env) && $env !== '' ? $env : config()->string('fluxie.build');
    }

    public function release(): ?Version
    {
        return Version::parse($this->current());
    }
}
