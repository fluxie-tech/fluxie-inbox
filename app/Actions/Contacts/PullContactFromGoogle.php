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

    private const RENEW_SECONDS = 5;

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

        $email = $this->account->current()->account_email ?? '';
        $deadline = now()->addSeconds(self::DEADLINE_SECONDS);

        try {
            try {
                $person = (new PeopleClient($token, $email, $deadline))->getContact((string) $contact->google_resource_name);
            } catch (GooglePeopleException $e) {
                // O token pareceu válido e o Google recusou: renova uma vez, se ainda há tempo.
                if ($e->reason !== 'unauthorized' || now()->addSeconds(self::RENEW_SECONDS)->greaterThan($deadline)) {
                    throw $e;
                }

                $renewed = $this->account->renew() ?? throw $e;
                $person = (new PeopleClient($renewed, $email, $deadline))->getContact((string) $contact->google_resource_name);
            }
        } catch (GooglePeopleException $e) {
            Log::warning('Google: leitura do botão falhou', ['reason' => $e->reason]);

            // Só uma nova autorização resolve token recusado ou escopo faltando.
            if (in_array($e->reason, ['unauthorized', 'insufficient_scope'], true)) {
                $this->account->markNeedsReauth($e->reason);
            }

            return 'error';
        }

        return $person ?? 'gone';
    }
}
