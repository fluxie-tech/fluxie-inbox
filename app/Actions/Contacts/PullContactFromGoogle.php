<?php

namespace App\Actions\Contacts;

use App\Models\Contact;
use App\Services\Google\GoogleAccount;
use App\Services\Google\GooglePeopleException;
use App\Services\Google\GooglePerson;
use App\Services\Google\GoogleToContact;
use App\Services\Google\PeopleClient;
use Illuminate\Support\Facades\Log;

use function in_array;

/** O botão "Atualizar do Google": `preview` mostra o que mudaria; `confirm` relê o Google e aplica por cima do cadastro. */
class PullContactFromGoogle
{
    // Conta desde antes do refresh do token e cabe uma renovação mais as leituras.
    private const DEADLINE_SECONDS = 30;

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
            $person = $this->account->withRenewal($token, $deadline, fn (string $t): ?GooglePerson => (new PeopleClient($t, $email, $deadline))->getContact((string) $contact->google_resource_name));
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
