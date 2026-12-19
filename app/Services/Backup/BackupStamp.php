<?php

declare(strict_types=1);

namespace App\Services\Backup;

use Carbon\CarbonImmutable;

use function substr;

/** A data no nome dos arquivos de backup e dos bancos guardados: `AAAAMMDDHHMM`, no fuso de exibição. */
final class BackupStamp
{
    /** `$stamp`: exatamente 12 dígitos (quem chama confere por regex). */
    public static function parse(string $stamp, string $zone): CarbonImmutable
    {
        $part = fn (int $from, int $length): int => (int) substr($stamp, $from, $length);

        return CarbonImmutable::now($zone)->setDateTime($part(0, 4), $part(4, 2), $part(6, 2), $part(8, 2), $part(10, 2));
    }
}
