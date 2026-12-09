<?php

namespace App\Services\Bot\Answers;

/**
 * Telefone brasileiro com DDD (10 ou 11 dígitos); aceita `+55` na frente. O celular de 11 dígitos começa com 9 depois do DDD.
 * Os pedaços do número podem vir separados por espaço, ponto ou hífen, mas não se juntam a outro número da frase.
 */
final class Telefone implements Answer
{
    public function parse(string $text): ?string
    {
        $pattern = '/(?<!\d)(?:\+?55[\s.-]?)?\(?([1-9][1-9])\)?[\s.-]?(9?)[\s.-]?(\d{4})[\s.-]?(\d{4})(?!\d)/';

        return preg_match($pattern, $text, $m) === 1 ? sprintf('(%s) %s-%s', $m[1], $m[2].$m[3], $m[4]) : null;
    }
}
