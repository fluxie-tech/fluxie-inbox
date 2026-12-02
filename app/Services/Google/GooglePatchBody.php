<?php

namespace App\Services\Google;

/** O corpo do PATCH: só os campos da máscara, com o que o Google já tem somado ou preservado (nunca apagado). */
final class GooglePatchBody
{
    /**
     * @param  array<string, mixed>  $person
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public static function build(array $person, array $fields, GooglePerson $google): array
    {
        $body = GoogleOrganization::merge(GoogleLists::merge(GooglePhones::merge($person, $fields, $google), $fields, $google), $fields, $google);

        return array_intersect_key($body, array_flip($fields));
    }
}
