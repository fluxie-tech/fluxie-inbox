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

        // A data é montada em UTC e só depois lida no fuso: a hora repetida do fim do horário de verão não depende do momento da leitura.
        return CarbonImmutable::now('UTC')->setDateTime($part(0, 4), $part(4, 2), $part(6, 2), $part(8, 2), $part(10, 2))->shiftTimezone($zone);
    }
}
