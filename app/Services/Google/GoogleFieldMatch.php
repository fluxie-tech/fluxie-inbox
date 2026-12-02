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
            $field === 'emailAddresses' => in_array(strtolower($text('value') ?? ''), array_map(strtolower(...), $google->emails), true),
            $field === 'organizations' => $text('name') === $google->company && $text('title') === $google->jobTitle,
            $field === 'addresses' => in_array($text('formattedValue'), $google->addresses, true),
            $field === 'biographies' => $text('value') === $google->notes,
            $field === 'birthdays' => ($item['date'] ?? null) == $google->birthday, // chaves em ordem diferente: `==` de propósito
            $field === 'urls' => array_filter($items, fn (mixed $url): bool => ! is_array($url) || ! in_array($url['value'] ?? null, $google->urls, true)) === [],
            default => false,
        };
    }
}
