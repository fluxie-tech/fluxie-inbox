<?php

namespace App\Services\Bot\Answers;

use function preg_match;

/** CEP de 8 dígitos (01310100, 01310-100, 01.310.100): só espaço e pontuação entre os pedaços, sem pular para outro número da frase. */
final class Cep implements Answer
{
    public function parse(string $text): ?string
    {
        return preg_match('/(?<!\d)(\d{2})\s*\.?\s*(\d{3})\s*[\s.\/_-]?\s*(\d{3})(?!\d)/', $text, $m) === 1 ? $m[1].$m[2].'-'.$m[3] : null;
    }
}
