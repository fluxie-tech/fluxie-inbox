<?php

namespace App\Services\Bot\Answers;

use function filter_var;

final class Email implements Answer
{
    public function parse(string $text): ?string
    {
        return filter_var($text, FILTER_VALIDATE_EMAIL) !== false ? $text : null;
    }
}
