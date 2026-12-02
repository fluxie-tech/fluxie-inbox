<?php

namespace App\Services\Google;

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
            $field === 'names' => $text('unstructuredName') === $google->name,
            GoogleLists::handles($field) => ! GoogleLists::adds($field, $person, $google),
            $field === 'organizations' => $text('name') === $google->company && $text('title') === $google->jobTitle,
            $field === 'biographies' => $text('value') === $google->notes,
            $field === 'birthdays' => ($item['date'] ?? null) == $google->birthday, // chaves em ordem diferente: `==` de propósito
            default => false,
        };
    }
}
