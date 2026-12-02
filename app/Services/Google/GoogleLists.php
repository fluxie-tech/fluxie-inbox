<?php

namespace App\Services\Google;

/** Campos de vários valores do contato (e-mails, endereços, sites): os do app são somados aos do Google, nunca os substituem. */
final class GoogleLists
{
    /** Campo => [chave do valor, propriedade do `GooglePerson`, ignora caixa]. */
    private const FIELDS = [
        'emailAddresses' => ['value', 'emails', true],
        'addresses' => ['formattedValue', 'addresses', false],
        'urls' => ['value', 'urls', false],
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
     * Os valores do Google primeiro e, depois, os do app que ainda não estão lá (sem repetir); só os campos da máscara.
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
            $merged = array_map(fn (string $value): array => [$key => $value], $google->{$property});
            $seen = array_map($norm, $google->{$property});

            foreach (is_array($person[$field] ?? null) ? $person[$field] : [] as $item) {
                $value = is_array($item) && is_string($item[$key] ?? null) ? trim($item[$key]) : '';

                if ($value !== '' && ! in_array($norm($value), $seen, true)) {
                    $merged[] = [$key => $value];
                    $seen[] = $norm($value);
                }
            }

            $person[$field] = $merged;
        }

        return $person;
    }
}
