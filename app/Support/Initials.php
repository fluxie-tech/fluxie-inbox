<?php

namespace App\Support;

use function array_filter;
use function array_values;
use function count;
use function explode;
use function mb_substr;
use function strtolower;
use function strtoupper;
use function trim;

/** Iniciais de um nome, pela mesma regra do `flux:avatar`, para o cartão da Fila e o `x-avatar` mostrarem as mesmas letras. */
final class Initials
{
    public static function of(string $name): string
    {
        $parts = array_values(array_filter(explode(' ', trim($name))));

        return match (true) {
            count($parts) > 1 => strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[1], 0, 1)),
            count($parts) === 1 => strtoupper(mb_substr($parts[0], 0, 1)).strtolower(mb_substr($parts[0], 1, 1)),
            default => '',
        };
    }
}
