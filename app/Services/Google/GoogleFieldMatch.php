<?php

namespace App\Services\Google;

use function is_array;
use function is_string;
use function mb_strlen;
use function str_starts_with;

/** Diz se o valor de um campo do `Person` do app já é o que o contato tem no Google (para não reenviar o que não mudou). */
final class GoogleFieldMatch
{
    /** @param  array<string, mixed>  $person */
    public static function same(string $field, array $person, GooglePerson $google): bool
    {
        $items = is_array($person[$field] ?? null) ? $person[$field] : [];
        $item = is_array($items[0] ?? null) ? $items[0] : [];
        $text = fn (string $key): ?string => is_string($item[$key] ?? null) ? $item[$key] : null;

        return match (true) {
            $item === [] => false,
            $field === 'names' => self::sameName($text('unstructuredName'), $google->name),
            GoogleLists::handles($field) => ! GoogleLists::adds($field, $person, $google),
            $field === 'organizations' => ! GoogleOrganization::differs($person, $google),
            $field === 'biographies' => $text('value') === $google->notes,
            $field === 'birthdays' => ($item['date'] ?? null) == $google->birthday, // chaves em ordem diferente: `==` de propósito
            default => false,
        };
    }

    /** O app guarda o nome do Google cortado em 120 caracteres: o corte conta como igual, senão a próxima edição o encurtaria lá. */
    private static function sameName(?string $app, ?string $google): bool
    {
        return $app === $google || ($app !== null && $google !== null && mb_strlen($app) === 120 && str_starts_with($google, $app));
    }
}
