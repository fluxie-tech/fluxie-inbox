<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Services\Google\GoogleAccount;
use App\Services\Google\GooglePeopleException;
use App\Services\Google\GooglePerson;
use App\Services\Google\GoogleToContact;
use App\Services\Google\PeopleClient;
use App\Settings\GoogleSettings;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Passada única: traz o cadastro do Google para os contatos que já estavam ligados antes da chave existir. Até 200 por rodada
 * (a varredura despacha de novo enquanto sobrar). Só marca `google_pulled_at` o que o Google respondeu; erro de rede, token ou
 * 429 não marca ninguém, e a próxima rodada tenta de novo. Os criados pelo app já nasceram do que o app tinha: ganham só a marca.
 */
class PullFromGoogleJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const BATCH = 200;

    // Prazo único das chamadas e esperas: cabe no `timeout` do job, como no envio.
    private const DEADLINE_SECONDS = 90;

    // O tempo limite do refresh em `GoogleAccount`: só se renova com este tempo de sobra.
    private const RENEW_SECONDS = 15;

    public int $tries = 1;

    public int $timeout = 110;

    // Pouco acima do `timeout`: se o worker morrer, o bloqueio de unicidade não prende a passada para sempre.
    public int $uniqueFor = 130;

    public function __construct()
    {
        $this->onQueue('google');
    }

    /** @return Builder<Contact> */
    public static function toRead(): Builder
    {
        return Contact::query()->whereNotNull('google_resource_name')->whereNull('google_pulled_at');
    }

    public function uniqueId(): string
    {
        return 'pull-from-google';
    }

    public function handle(GoogleAccount $account, GoogleToContact $puller): void
    {
        if (! GoogleSettings::autoCreate()) {
            return;
        }

        $contacts = self::toRead()->orderBy('id')->limit(self::BATCH)->get();
        $token = $contacts->isEmpty() ? null : $account->accessToken();

        if ($token === null) {
            return;
        }

        $isCreated = fn (Contact $c): bool => $c->google_auto_at !== null && $c->google_payload_hash !== null;
        $this->mark(array_values(array_map(fn (Contact $c): int => $c->id, $contacts->filter($isCreated)->all())));
        $toRead = $contacts->reject($isCreated);

        // Nome fora do padrão derrubaria o lote inteiro (`bad_request`) e não há o que ler: marca e segue com os válidos.
        $invalid = $toRead->reject(fn (Contact $c): bool => PeopleClient::isResourceName((string) $c->google_resource_name));
        $this->mark(array_values(array_map(fn (Contact $c): int => $c->id, $invalid->all())));
        $toRead = $toRead->diff($invalid);

        $found = $toRead->isEmpty() ? [] : $this->fetch($account, $token, array_values(array_map(fn (Contact $c): string => (string) $c->google_resource_name, $toRead->all())));

        foreach ($toRead as $contact) {
            $name = (string) $contact->google_resource_name;

            if (! array_key_exists($name, $found)) {
                continue;
            }

            $person = $found[$name];
            try {
                $person === null ? $this->mark([$contact->id]) : $puller->apply($contact, $person, false);
            } catch (ModelNotFoundException) {
                // Apagado no meio da rodada: não há mais o que ler.
            }
        }
    }

    /**
     * Sem resposta (rede, token, 429) devolve vazio: ninguém é marcado e a próxima rodada tenta de novo.
     *
     * @param  list<string>  $names
     * @return array<string, ?GooglePerson>
     */
    private function fetch(GoogleAccount $account, string $token, array $names): array
    {
        $email = $account->current()->account_email ?? '';
        $deadline = now()->addSeconds(self::DEADLINE_SECONDS);

        try {
            try {
                return (new PeopleClient($token, $email, $deadline))->batchGet($names);
            } catch (GooglePeopleException $e) {
                // O token pareceu válido e o Google recusou: renova uma vez.
                if ($e->reason !== 'unauthorized') {
                    throw $e;
                }

                // Sem tempo ou sem token novo (falha passageira do refresh) não é revogação: só tenta de novo na próxima rodada.
                if (now()->addSeconds(self::RENEW_SECONDS)->greaterThan($deadline)) {
                    throw new GooglePeopleException('unavailable');
                }

                $renewed = $account->renew() ?? throw new GooglePeopleException('unavailable');

                return (new PeopleClient($renewed, $email, $deadline))->batchGet($names);
            }
        } catch (GooglePeopleException $e) {
            Log::warning('Google: passada de leitura falhou', ['reason' => $e->reason]);

            // Só uma nova autorização resolve token recusado ou escopo faltando.
            if (in_array($e->reason, ['unauthorized', 'insufficient_scope'], true)) {
                $account->markNeedsReauth($e->reason);
            }

            return [];
        }
    }

    /** @param list<int> $ids */
    private function mark(array $ids): void
    {
        Contact::query()->whereIn('id', $ids)->toBase()->update(['google_pulled_at' => now()]);
    }
}
