<?php

declare(strict_types=1);

namespace App\Services\Bot\Answers;

use function checkdate;
use function preg_match;
use function sprintf;

/** Data `dd/mm/aaaa` que existe no calendário (zero à esquerda é opcional). */
final class Data implements Answer
{
    public function parse(string $text): ?string
    {
        if (preg_match('#^\s*(?<dia>\d{1,2})/(?<mes>\d{1,2})/(?<ano>\d{4})\s*$#', $text, $m) !== 1 || ! checkdate((int) $m['mes'], (int) $m['dia'], (int) $m['ano'])) {
            return null;
        }

        return sprintf('%02d/%02d/%04d', $m['dia'], $m['mes'], $m['ano']);
    }
}
