<?php

namespace App\Services\Google;

use App\Models\Contact;
use App\Support\PhoneFormat;

use function array_filter;
use function array_map;
use function in_array;
use function preg_replace;
use function str_ends_with;
use function str_starts_with;
use function substr;
use function trim;

/** Acha no Google o contato que já existe para um cliente do app, pelo telefone ou pelo e-mail. */
class GoogleContactFinder
{
    /**
     * A busca do Google é por prefixo e o telefone pode estar salvo de qualquer jeito (com `+`, sem 55, sem o 9): busca pelas
     * três formas, mas só liga quem tem um telefone que, normalizado, é o do contato (DDD incluído); o fim igual nunca basta.
     */
    public function find(PeopleClient $client, Contact $contact): ?GooglePerson
    {
        foreach ($this->phoneQueries($contact) as $query) {
            foreach ($client->searchContacts($query) as $candidate) {
                if ($this->hasPhoneOf($contact, $candidate)) {
                    return $candidate;
                }
            }
        }

        $email = \strtolower(trim((string) $contact->email));

        if ($email === '') {
            return null;
        }

        foreach ($client->searchContacts($email) as $candidate) {
            if (in_array($email, array_map(strtolower(...), $candidate->emails), true)) {
                return $candidate;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function phoneQueries(Contact $contact): array
    {
        $waId = (string) $contact->wa_id;

        if (! str_ends_with($waId, '@c.us')) {
            return [];
        }

        $digits = (string) preg_replace('/\D/', '', $waId);
        $queries = ['+'.$digits];

        if (str_starts_with($digits, '55')) {
            $queries[] = substr($digits, 2);
        }

        return [...$queries, substr($digits, -8)];
    }

    private function hasPhoneOf(Contact $contact, GooglePerson $candidate): bool
    {
        $variants = PhoneFormat::variants((string) $contact->wa_id);

        return array_filter($candidate->phones, fn (string $phone): bool => in_array(PhoneFormat::toWaId($phone), $variants, true)) !== [];
    }
}
