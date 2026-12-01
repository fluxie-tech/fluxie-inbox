<?php

namespace App\Services\Google;

use App\Models\Contact;
use App\Settings\GoogleSettings;
use App\Support\PhoneFormat;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * Espelha um contato editado no Google Contatos (só de ida). Devolve `created`, `linked` (só ligado ao que já existia, no envio automático), `updated`, `unchanged`, `skipped` ou `failed`
 * e nunca lança erro do Google: a falha fica em `contacts.google_error`, para a ficha mostrar e a rotina reenviar.
 *
 * Contato que já existe no Google (mesmo telefone ou e-mail) é adotado, nunca duplicado, e nesse primeiro envio só vão os
 * campos que o app tem. Depois, o contato já espelhado leva a máscara completa e o campo esvaziado no app é limpo lá.
 */
class SyncContactToGoogle
{
    /** Um envio nunca passa disto, contando desde antes do refresh do token (15 s), as chamadas, as esperas e a renovação; o job tem 110 s. */
    private const DEADLINE_SECONDS = 90;

    /** O tempo limite do refresh em `GoogleAccount`: só se renova com este tempo de sobra. */
    private const RENEW_SECONDS = 15;

    public function __construct(private readonly GoogleAccount $account, private readonly ContactToPerson $mapper) {}

    public function __invoke(Contact $contact): string
    {
        if (! $this->account->isConnected() || ! $this->mapper->isEligible($contact)) {
            return $this->skip($contact);
        }

        $auto = $this->mapper->isAuto($contact) && $contact->edited_at === null;
        $person = $this->mapper->map($contact);

        if ($auto) {
            $person = array_intersect_key($person, ['names' => true, 'phoneNumbers' => true]);
        }

        $hash = $this->mapper->hash($person);

        if ($contact->google_resource_name !== null && $contact->google_payload_hash === $hash) {
            $this->settle($contact, []);

            return 'unchanged';
        }

        $deadline = now()->addSeconds(self::DEADLINE_SECONDS);
        $token = $this->account->accessToken();
        $contact->forceFill(['google_attempted_at' => now()])->save();

        if ($token === null) {
            return $this->fail($contact, $this->account->current()->last_error ?? 'token_unavailable');
        }

        try {
            [$result, $google] = $this->pushRenewingOnce($token, $contact, $person, $auto, $deadline);
        } catch (GooglePeopleException $e) {
            return $this->fail($contact, $e->reason, $e);
        }

        $this->settle($contact, [
            'google_resource_name' => $google->resourceName,
            'google_etag' => $google->etag,
            'google_payload_hash' => $result === 'linked' ? null : $hash,
        ]);

        return $result;
    }

    /** Conectado mas inelegível: registra a tentativa, senão o contato preso voltaria no começo de toda varredura (com a chave desligada ele nem é pendente). */
    private function skip(Contact $contact): string
    {
        if ($this->account->isConnected() && ($contact->edited_at !== null || GoogleSettings::autoCreate())) {
            Contact::query()->whereKey($contact->id)->toBase()->update(['google_attempted_at' => now()]);
        }

        return 'skipped';
    }

    /**
     * 401 com um token que parecia válido (revogado, relógio, rotação): renova uma vez e tenta de novo antes de pedir ao
     * administrador que reconecte a conta.
     *
     * @param  array<string, mixed>  $person
     * @return array{string, GooglePerson}
     */
    private function pushRenewingOnce(string $token, Contact $contact, array $person, bool $auto, CarbonInterface $deadline): array
    {
        try {
            return $this->push(new PeopleClient($token, $this->accountEmail(), $deadline), $contact, $person, $auto);
        } catch (GooglePeopleException $e) {
            if ($e->reason === 'unauthorized' && now()->addSeconds(self::RENEW_SECONDS)->greaterThan($deadline)) {
                throw new GooglePeopleException('unavailable');
            }

            $renewed = $e->reason === 'unauthorized' ? $this->account->renew() : null;

            if ($renewed === null) {
                throw $e;
            }

            return $this->push(new PeopleClient($renewed, $this->accountEmail(), $deadline), $contact, $person, $auto);
        }
    }

    /**
     * @param  array<string, mixed>  $person
     * @return array{string, GooglePerson}
     */
    private function push(PeopleClient $client, Contact $contact, array $person, bool $auto): array
    {
        $known = $contact->google_resource_name === null ? null : $client->getContact($contact->google_resource_name);

        if ($known !== null) {
            // Sem hash nunca houve PATCH: o contato só foi ligado e o Google tem dados que o app não tem, que não se apagam.
            $fields = $contact->google_payload_hash === null ? array_keys($person) : $this->mapper->fields();

            return ['updated', $this->update($client, $known, $person, $fields)];
        }

        $existing = $this->findExisting($client, $contact);

        if ($existing !== null && $auto) {
            return ['linked', $existing];
        }

        if ($existing !== null) {
            return ['updated', $this->update($client, $existing, $person, array_keys($person))];
        }

        return ['created', $client->createContact($person)];
    }

    /**
     * `etag` velho (alguém mexeu no contato no Google): relê e tenta uma vez.
     *
     * @param  array<string, mixed>  $person
     * @param  list<string>  $fields
     */
    private function update(PeopleClient $client, GooglePerson $current, array $person, array $fields): GooglePerson
    {
        $current = $this->withEtag($client, $current);

        try {
            return $client->updateContact($current, GooglePhones::merge($person, $fields, $current), $fields);
        } catch (GooglePeopleException $e) {
            $fresh = $e->reason === 'conflict' ? $client->getContact($current->resourceName) : null;

            if ($fresh === null) {
                throw $e;
            }

            return $client->updateContact($fresh, GooglePhones::merge($person, $fields, $fresh), $fields);
        }
    }

    /**
     * A escrita exige o `etag` da fonte CONTACT, e a busca nem sempre o traz: sem ele o Google recusa com 400. Relê o contato
     * (leitura direta sempre traz) e, se ainda faltar, falha aqui com o motivo no log em vez de mandar um PATCH que será recusado.
     */
    private function withEtag(PeopleClient $client, GooglePerson $person): GooglePerson
    {
        if ($person->etag !== '') {
            return $person;
        }

        $fresh = $client->getContact($person->resourceName);

        if ($fresh === null || $fresh->etag === '') {
            throw new GooglePeopleException('invalid_response', null, 'sem etag da fonte CONTACT para atualizar '.$person->resourceName.'; fontes: '.implode(',', $fresh->sources ?? $person->sources));
        }

        return $fresh;
    }

    private function accountEmail(): string
    {
        return $this->account->current()->account_email ?? '';
    }

    /**
     * A busca do Google é por prefixo e o telefone pode estar salvo de qualquer jeito (com `+`, sem 55, sem o 9): busca pelas
     * três formas, mas só liga quem tem um telefone que, normalizado, é o do contato (DDD incluído); o fim igual nunca basta.
     */
    private function findExisting(PeopleClient $client, Contact $contact): ?GooglePerson
    {
        foreach ($this->phoneQueries($contact) as $query) {
            foreach ($client->searchContacts($query) as $candidate) {
                if ($this->hasPhoneOf($contact, $candidate)) {
                    return $candidate;
                }
            }
        }

        $email = strtolower(trim((string) $contact->email));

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
        if (! str_ends_with((string) $contact->wa_id, '@c.us')) {
            return [];
        }

        $digits = (string) preg_replace('/\D/', '', (string) $contact->wa_id);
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

    /**
     * Marca o contato como em dia. `google_synced_at` e `updated_at` recebem o mesmo instante: é assim que a varredura
     * sabe que nada mudou desde o envio (`Contact::scopePendingGoogle`).
     *
     * @param  array<string, mixed>  $mirror
     */
    private function settle(Contact $contact, array $mirror): void
    {
        $now = now();

        $contact->forceFill($mirror + ['google_synced_at' => $now, 'google_error' => null, 'updated_at' => $now])->save();
    }

    private function fail(Contact $contact, string $reason, ?GooglePeopleException $error = null): string
    {
        $contact->forceFill(['google_error' => $reason])->save();

        // O código curto vai para a ficha; o motivo que o Google devolveu (campo recusado) só para o log do worker.
        Log::warning('Envio de contato ao Google falhou', [
            'contact' => $contact->id,
            'reason' => $reason,
            'http' => $error?->httpStatus,
            'detail' => $error?->detail,
        ]);

        // Só uma nova autorização resolve token recusado ou escopo faltando; um 403 comum é só deste contato, e os demais
        // erros a rotina reenvia depois.
        if (in_array($reason, ['unauthorized', 'insufficient_scope'], true)) {
            $this->account->markNeedsReauth($reason);
        }

        return 'failed';
    }
}
