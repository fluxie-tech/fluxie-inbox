<?php

namespace App\Services\Bot\Answers;

use Illuminate\Support\Str;

use function array_unique;
use function count;
use function ord;
use function sprintf;
use function str_split;
use function strlen;
use function substr;

final class Cpf implements Answer
{
    public function parse(string $text): ?string
    {
        $cpf = Str::numbers($text);

        if (strlen($cpf) !== 11 || count(array_unique(str_split($cpf))) === 1) {
            return null;
        }

        $base = substr($cpf, 0, 9);
        $first = $this->digit($base);

        if ($cpf !== $base.$first.$this->digit($base.$first)) {
            return null;
        }

        return sprintf('%s.%s.%s-%s', substr($cpf, 0, 3), substr($cpf, 3, 3), substr($cpf, 6, 3), substr($cpf, 9));
    }

    private function digit(string $base): int
    {
        $sum = 0;

        foreach (str_split($base) as $i => $char) {
            $sum += (ord($char) - 48) * (strlen($base) + 1 - $i);
        }

        $digit = ($sum * 10) % 11;

        return $digit === 10 ? 0 : $digit;
    }
}
