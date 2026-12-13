<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Password;
use LogicException;

/** Requisitos ligados em `Password::default()` no ambiente atual: a fonte única que o servidor valida e a tela mostra. */
final class PasswordRequirements
{
    /**
     * @return array<string, int|true> chave => mínimo de caracteres (min) ou true (mixedCase, letters, numbers, symbols)
     *
     * @throws LogicException quando `Password::defaults` liga uma regra que a tela não sabe mostrar (a lista ficaria menor que a do servidor)
     */
    public static function current(): array
    {
        $aplicadas = Password::default()->appliedRules();
        if ($aplicadas['max'] !== null || $aplicadas['uncompromised'] === true || $aplicadas['customRules'] !== []) {
            throw new LogicException('Password::defaults liga max, uncompromised ou customRules, que a lista de requisitos ainda não mostra.');
        }

        $requisitos = ['min' => Arr::integer($aplicadas, 'min')];

        foreach (['mixedCase', 'letters', 'numbers', 'symbols'] as $chave) {
            if (Arr::boolean($aplicadas, $chave)) {
                $requisitos[$chave] = true;
            }
        }

        return $requisitos;
    }
}
