<?php

namespace App\Services\Bot\Answers;

final class Numero implements Answer
{
    public function parse(string $text): ?string
    {
        return preg_match('/^\d+$/', $text) === 1 ? $text : null;
    }
}
