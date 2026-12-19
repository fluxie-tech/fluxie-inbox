<?php

declare(strict_types=1);

namespace App\Support;

use function is_numeric;

/** Inteiro vindo de fora: `(int)` de número fora da faixa do int vira exceção no PHP 8.5, então compara antes de converter. */
final class BoundedInt
{
    /** O valor como inteiro (parte inteira) se for numérico e estiver em `$min`..`$max`; senão nulo. */
    public static function from(mixed $value, int|float $min, int|float $max): ?int
    {
        return is_numeric($value) && $value >= $min && $value <= $max ? (int) $value : null;
    }
}
