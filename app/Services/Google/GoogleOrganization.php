<?php

namespace App\Services\Google;

use function array_filter;
use function array_flip;
use function array_intersect_key;
use function array_replace;
use function in_array;
use function is_array;
use function is_string;

/** A organização (empresa e cargo): vai a entrada do Google intacta, só com os subcampos que o app tem sobrepostos; o vazio no app preserva o de lá. */
final class GoogleOrganization
{
    /** @param  array<string, mixed>  $person */
    public static function differs(array $person, GooglePerson $google): bool
    {
        $current = $google->organizationEntries[0] ?? [];

        foreach (self::overlay($person) as $key => $value) {
            if (($current[$key] ?? null) !== $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $person
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public static function merge(array $person, array $fields, GooglePerson $google): array
    {
        $overlay = self::overlay($person);

        if (! in_array('organizations', $fields, true) || $overlay === []) {
            return $person;
        }

        $entries = $google->organizationEntries;
        $entries[0] = array_replace($entries[0] ?? [], $overlay);
        $person['organizations'] = $entries;

        return $person;
    }

    /**
     * @param  array<string, mixed>  $person
     * @return array<string, string>
     */
    private static function overlay(array $person): array
    {
        $organizations = is_array($person['organizations'] ?? null) ? $person['organizations'] : [];
        $item = is_array($organizations[0] ?? null) ? $organizations[0] : [];

        return array_filter(array_intersect_key($item, array_flip(['name', 'title'])), fn (mixed $value): bool => is_string($value) && $value !== '');
    }
}
