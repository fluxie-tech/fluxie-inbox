<?php

namespace App\Services\Bot\Answers;

/** CEP de 8 dígitos (01310100, 01310-100, 01.310-100): os dígitos têm de vir juntos, sem pular para outro número da frase. */
final class Cep implements Answer
{
    public function parse(string $text): ?string
    {
        return preg_match('/(?<!\d)(\d{2})\.?(\d{3})[\s-]?(\d{3})(?!\d)/', $text, $m) === 1 ? $m[1].$m[2].'-'.$m[3] : null;
    }
}
