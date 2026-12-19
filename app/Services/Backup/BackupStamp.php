<?php

declare(strict_types=1);

namespace App\Services\Backup;

use Carbon\CarbonImmutable;

use function array_map;
use function str_split;

/** A data no nome dos arquivos de backup e dos bancos guardados: `AAAAMMDDHHMM`, no fuso de exibição. */
final class BackupStamp
{
    /** `$stamp`: exatamente 12 dígitos (quem chama confere por regex). */
    public static function parse(string $stamp, string $zone): CarbonImmutable
    {
        [$century, $year, $month, $day, $hour, $minute] = array_map(intval(...), str_split($stamp, 2));

        // A data é montada em UTC e só depois lida no fuso: a hora repetida do fim do horário de verão não depende do momento da leitura.
        return CarbonImmutable::now('UTC')->setDateTime($century * 100 + $year, $month, $day, $hour, $minute)->shiftTimezone($zone);
    }
}
