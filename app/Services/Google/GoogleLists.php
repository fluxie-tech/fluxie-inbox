<?php

namespace App\Services\Google;

use function array_map;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function strtolower;
use function trim;

/** Campos de vários valores do contato (e-mails, endereços, sites): os do app são somados aos do Google, nunca os substituem. */
final class GoogleLists
{
    /** Campo => [chave do valor, entradas da fonte CONTACT no `GooglePerson`, ignora caixa]. */
    private const FIELDS = [
        'emailAddresses' => ['value', 'emailEntries', true],
        'addresses' => ['formattedValue', 'addressEntries', false],
        'urls' => ['value', 'urlEntries', false],
    ];

    public static function handles(string $field): bool
    {
        return isset(self::FIELDS[$field]);
    }

    /**
     * O app tem algum valor do campo que o Google ainda não tem.
     *
     * @param  array<string, mixed>  $person
     */
    public static function adds(string $field, array $person, GooglePerson $google): bool
    {
        $merged = self::merge($person, [$field], $google)[$field];

        return is_array($merged) && count($merged) > count($google->{self::FIELDS[$field][1]});
    }

    /**
     * As entradas do Google (só da fonte CONTACT, intactas) primeiro e, depois, os valores do app que ainda não estão lá (sem repetir);
     * só os campos da máscara.
     *
     * @param  array<string, mixed>  $person
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public static function merge(array $person, array $fields, GooglePerson $google): array
    {
        foreach (self::FIELDS as $field => [$key, $property, $ignoreCase]) {
            if (! in_array($field, $fields, true)) {
                continue;
            }

            $norm = fn (string $value): string => $ignoreCase ? strtolower(trim($value)) : trim($value);
            $merged = $google->{$property};
            $seen = array_map(fn (array $entry): string => $norm(self::text($entry, $key)), $merged);

            foreach (is_array($person[$field] ?? null) ? $person[$field] : [] as $item) {
                $value = is_array($item) ? trim(self::text($item, $key)) : '';

                if ($value !== '' && ! in_array($norm($value), $seen, true)) {
                    $merged[] = [$key => $value];
                    $seen[] = $norm($value);
                }
            }

            $person[$field] = $merged;
        }

        return $person;
    }

    /** @param  array<mixed>  $entry */
    private static function text(array $entry, string $key): string
    {
        return is_string($entry[$key] ?? null) ? $entry[$key] : '';
    }
}
