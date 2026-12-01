<?php

namespace App\Services\Google;

use App\Support\PhoneFormat;

/** Telefones de uma atualização: os do app somados aos que o contato já tem no Google. */
final class GooglePhones
{
    /**
     * O Google substitui os telefones da máscara: o app soma os dele aos que já estavam lá (os do Google primeiro, sem repetir o
     * mesmo número com ou sem 55 e nono dígito) e nunca apaga telefone do Google.
     *
     * @param  array<string, mixed>  $person
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public static function merge(array $person, array $fields, GooglePerson $google): array
    {
        if (! in_array('phoneNumbers', $fields, true)) {
            return $person;
        }

        $merged = $google->phoneEntries;
        $seen = array_merge(...array_map(fn (array $entry): array => self::phoneKeys($entry['value']), $merged) ?: [[]]);

        foreach (is_array($person['phoneNumbers'] ?? null) ? $person['phoneNumbers'] : [] as $entry) {
            $keys = self::phoneKeys(is_array($entry) && is_string($entry['value'] ?? null) ? $entry['value'] : '');

            if (array_intersect($keys, $seen) === []) {
                $merged[] = $entry;
                $seen = array_merge($seen, $keys);
            }
        }

        return $merged === [] ? array_diff_key($person, ['phoneNumbers' => true]) : ['phoneNumbers' => $merged] + $person;
    }

    /**
     * Os dígitos do número e de sua variante com/sem nono dígito; sem DDI conhecido, só os dígitos digitados.
     *
     * @return list<string>
     */
    private static function phoneKeys(string $phone): array
    {
        $waId = PhoneFormat::toWaId($phone);

        return $waId === null
            ? [(string) preg_replace('/\D/', '', $phone)]
            : array_map(fn (string $id): string => explode('@', $id)[0], PhoneFormat::variants($waId));
    }
}
