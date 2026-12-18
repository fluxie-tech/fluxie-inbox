<?php

namespace App\Services\Bot\Answers;

use function array_reverse;
use function array_unique;
use function count;
use function ord;
use function preg_replace;
use function sprintf;
use function str_split;
use function strtoupper;
use function substr;

/** CNPJ numérico ou alfanumérico (12 posições de 0-9 e A-Z, mais 2 dígitos): módulo 11 com valor do caractere igual ao ASCII menos 48. */
final class Cnpj implements Answer
{
    public function parse(string $text): ?string
    {
        $cnpj = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $text));

        // Só 12 posições + 2 dígitos passam na conferência abaixo (o tamanho e os dois últimos dígitos saem dela).
        if (count(array_unique(str_split($cnpj))) === 1) {
            return null;
        }

        $base = substr($cnpj, 0, 12);
        $first = $this->digit($base);

        if ($cnpj !== $base.$first.$this->digit($base.$first)) {
            return null;
        }

        return sprintf('%s.%s.%s/%s-%s', substr($cnpj, 0, 2), substr($cnpj, 2, 3), substr($cnpj, 5, 3), substr($cnpj, 8, 4), substr($cnpj, 12));
    }

    private function digit(string $base): int
    {
        $sum = 0;

        foreach (array_reverse(str_split($base)) as $i => $char) {
            $sum += (ord($char) - 48) * (($i % 8) + 2);
        }

        $rest = $sum % 11;

        return $rest < 2 ? 0 : 11 - $rest;
    }
}
