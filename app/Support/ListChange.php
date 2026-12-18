<?php

namespace App\Support;

use function array_flip;
use function count;
use function intdiv;

/** Quantos cards mudaram entre dois desenhos de uma lista: os que entraram, os que saíram e os que trocaram de posição. */
final class ListChange
{
    /**
     * Quem manteve a ordem relativa (a maior subsequência crescente das posições antigas) não conta como movido: um card que
     * sobe do fim ao topo é uma mudança só, não todos os outros descendo.
     *
     * @param  list<int>  $before
     * @param  list<int>  $after
     */
    public static function count(array $before, array $after): int
    {
        $position = array_flip($before);
        $kept = [];

        foreach ($after as $id) {
            if (isset($position[$id])) {
                $kept[] = $position[$id];
            }
        }

        return (count($before) - count($kept)) + (count($after) - count($kept)) + (count($kept) - self::longestIncreasing($kept));
    }

    /** @param  list<int>  $values */
    private static function longestIncreasing(array $values): int
    {
        $tails = [];

        foreach ($values as $value) {
            $low = 0;
            $high = count($tails);

            while ($low < $high) {
                $mid = intdiv($low + $high, 2);
                $tails[$mid] < $value ? $low = $mid + 1 : $high = $mid;
            }

            $tails[$low] = $value;
        }

        return count($tails);
    }
}
