<?php

namespace App\Actions\Contacts;

use App\Models\Contact;
use App\Services\Google\GoogleAccount;
use App\Services\Google\GooglePeopleException;
use App\Services\Google\GooglePerson;
use App\Services\Google\GoogleToContact;
use App\Services\Google\PeopleClient;
use Illuminate\Support\Facades\Log;

/** O botão "Atualizar do Google": `preview` mostra o que mudaria; `confirm` relê o Google e aplica por cima do cadastro. */
class PullContactFromGoogle
{
    private const DEADLINE_SECONDS = 15;

    public function __construct(private readonly GoogleAccount $account, private readonly GoogleToContact $puller) {}

    /**
     * @return array{status: 'diff'|'same'|'gone'|'error', changes: array<string, array{0: mixed, 1: mixed}>}
     */
    public function preview(Contact $contact): array
    {
        $person = $this->read($contact);

        if (! $person instanceof GooglePerson) {
            return ['status' => $person, 'changes' => []];
        }

        $changes = $this->puller->diff($contact, $person, true);

        return ['status' => $changes === [] ? 'same' : 'diff', 'changes' => $changes];
    }

    /**
     * @return array{status: 'done'|'same'|'gone'|'error', changes: array<string, array{0: mixed, 1: mixed}>}
     */
    public function confirm(Contact $contact): array
    {
        $person = $this->read($contact);

        if (! $person instanceof GooglePerson) {
            return ['status' => $person, 'changes' => []];
        }

        $changes = $this->puller->apply($contact, $person, true);

        return ['status' => $changes === [] ? 'same' : 'done', 'changes' => $changes];
    }

    /** @return GooglePerson|'gone'|'error' */
    private function read(Contact $contact): GooglePerson|string
    {
        $token = $contact->google_resource_name === null ? null : $this->account->accessToken();

        if ($token === null) {
            return 'error';
        }

        try {
            $client = new PeopleClient($token, $this->account->current()->account_email ?? '', now()->addSeconds(self::DEADLINE_SECONDS));
            $person = $client->getContact((string) $contact->google_resource_name);
        } catch (GooglePeopleException $e) {
            Log::warning('Google: leitura do botão falhou', ['reason' => $e->reason]);

            return 'error';
        }

        return $person ?? 'gone';
    }
}
