<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Password;

/** Requisitos ligados em `Password::default()` no ambiente atual: a fonte única que o servidor valida e a tela mostra. */
final class PasswordRequirements
{
    /** @return array<string, int|true> chave => mínimo de caracteres (min) ou true (mixedCase, letters, numbers, symbols) */
    public static function current(): array
    {
        $aplicadas = Password::default()->appliedRules();
        $requisitos = ['min' => Arr::integer($aplicadas, 'min')];

        foreach (['mixedCase', 'letters', 'numbers', 'symbols'] as $chave) {
            if (Arr::boolean($aplicadas, $chave)) {
                $requisitos[$chave] = true;
            }
        }

        return $requisitos;
    }
}
