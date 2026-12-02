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
    // Conta desde antes do refresh do token e cabe uma renovação (RENEW_SECONDS) mais as leituras.
    private const DEADLINE_SECONDS = 30;

    // O tempo limite do refresh em `GoogleAccount`: só se renova com este tempo de sobra.
    private const RENEW_SECONDS = 15;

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
        $deadline = now()->addSeconds(self::DEADLINE_SECONDS);
        $token = $contact->google_resource_name === null ? null : $this->account->accessToken();

        if ($token === null) {
            return 'error';
        }

        $email = $this->account->current()->account_email ?? '';

        try {
            try {
                $person = (new PeopleClient($token, $email, $deadline))->getContact((string) $contact->google_resource_name);
            } catch (GooglePeopleException $e) {
                // O token pareceu válido e o Google recusou: renova uma vez, se ainda há tempo.
                if ($e->reason !== 'unauthorized') {
                    throw $e;
                }

                // Sem tempo ou sem token novo (falha passageira do refresh) não é revogação.
                if (now()->addSeconds(self::RENEW_SECONDS)->greaterThan($deadline)) {
                    throw new GooglePeopleException('unavailable');
                }

                $renewed = $this->account->renew() ?? throw new GooglePeopleException('unavailable');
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
