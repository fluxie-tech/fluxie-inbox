<?php

declare(strict_types=1);

namespace App\Services\Google;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

use function array_filter;
use function array_map;
use function count;
use function ctype_digit;
use function implode;
use function is_array;
use function min;
use function preg_match;
use function random_int;
use function rawurlencode;

/**
 * Cliente fino do People API (contatos). A escrita no Google é sequencial: quem chama garante um processo por vez.
 *
 * Repetição: 429 sempre (espera o `Retry-After` ou recua 1, 2, 4 s); 5xx e queda de rede só em leitura (GET), porque repetir
 * um POST que o Google pode ter aceitado duplicaria o contato.
 */
class PeopleClient
{
    private const BASE = 'https://people.googleapis.com/v1';

    private const READ_FIELDS = 'names,phoneNumbers,emailAddresses,organizations,addresses,biographies,birthdays,urls,metadata';

    private const BATCH_LIMIT = 200;

    private const MAX_ATTEMPTS = 4;

    // Garantia: um envio nunca passa de 90 s de chamadas e esperas (prazo único, `$deadline`); o job (`SyncContactToGoogleJob`) tem 110 s.
    private const TIMEOUT_SECONDS = 10;

    private const MAX_TOTAL_WAIT_SECONDS = 30;

    private const MAX_BACKOFF_SECONDS = 30;

    private const WARMUP_TTL_SECONDS = 600;

    private const WARMUP_WAIT_SECONDS = 3;

    /** Variação aleatória da espera, em milissegundos (de `JITTER_MIN_MS` a `JITTER_MAX_MS`). */
    private const JITTER_MIN_MS = 0;

    private const NO_JITTER_MS = 0;

    private const JITTER_MAX_MS = 250;

    private int $waitedSeconds = 0;

    public function __construct(private readonly string $accessToken, private readonly string $account = '', private readonly ?CarbonInterface $deadline = null) {}

    /**
     * A busca do Google é por prefixo e usa um cache preguiçoso: uma consulta vazia o aquece (uma vez por conta a cada 10 minutos) e só
     * alguns segundos depois a busca de verdade acha o contato; sem a espera o existente não aparece e vira duplicado.
     *
     * @return list<GooglePerson>
     */
    public function searchContacts(string $query): array
    {
        $this->warmUp();

        $results = $this->request('GET', '/people:searchContacts', ['query' => $query, 'readMask' => self::READ_FIELDS, 'pageSize' => 10])->json('results');
        $found = [];

        foreach (is_array($results) ? $results : [] as $result) {
            if (is_array($result) && is_array($result['person'] ?? null)) {
                $found[] = GooglePerson::fromApi($result['person']);
            }
        }

        return $found;
    }

    private function warmUp(): void
    {
        $key = 'google:warmup:'.$this->account;

        if (Cache::get($key) === true) {
            return;
        }

        $this->request('GET', '/people:searchContacts', ['query' => '', 'readMask' => self::READ_FIELDS, 'pageSize' => 10]);
        $this->assertTimeLeft(self::WARMUP_WAIT_SECONDS, 'unavailable');
        Cache::put($key, true, self::WARMUP_TTL_SECONDS);
        Sleep::for(self::WARMUP_WAIT_SECONDS)->seconds();
    }

    public function getContact(string $resourceName): ?GooglePerson
    {
        $this->assertResourceName($resourceName);

        try {
            return GooglePerson::fromApi($this->request('GET', '/'.$resourceName, ['personFields' => self::READ_FIELDS])->json());
        } catch (GooglePeopleException $e) {
            if ($e->reason === 'not_found') {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Lê vários contatos de uma vez (até 200). A chave é o nome pedido (o `resourceName` devolvido muda em contato mesclado);
     * `null` é contato que não existe mais; item com outro erro fica fora, para o chamador tentar de novo depois.
     *
     * @param  list<string>  $resourceNames
     * @return array<string, ?GooglePerson>
     */
    public function batchGet(array $resourceNames): array
    {
        if ($resourceNames === []) {
            return [];
        }

        if (count($resourceNames) > self::BATCH_LIMIT) {
            throw new GooglePeopleException('bad_request');
        }

        foreach ($resourceNames as $name) {
            $this->assertResourceName($name);
        }

        // `resourceNames` se repete sem colchetes; um array na query do Laravel viria como `resourceNames[0]`.
        $query = implode('&', array_map(fn (string $name): string => 'resourceNames='.rawurlencode($name), $resourceNames)).'&personFields='.rawurlencode(self::READ_FIELDS);

        return GoogleBatch::parse($this->request('GET', '/people:batchGet', $query)->json('responses'));
    }

    /**
     * @param  array<string, mixed>  $person
     */
    public function createContact(array $person): GooglePerson
    {
        return GooglePerson::fromApi($this->request('POST', '/people:createContact', ['personFields' => self::READ_FIELDS], $person)->json());
    }

    /**
     * Os campos da máscara são substituídos: um campo na máscara e ausente em `$person` é limpo no Google.
     *
     * @param  array<string, mixed>  $person
     * @param  list<string>  $fields
     */
    public function updateContact(GooglePerson $current, array $person, array $fields): GooglePerson
    {
        $this->assertResourceName($current->resourceName);

        // A fonte que se atualiza é identificada por `type` + `id` e versionada pelo `etag`; sem o `id` o Google responde 400.
        $source = array_filter(['type' => 'CONTACT', 'id' => $current->sourceId, 'etag' => $current->etag], fn (string $value): bool => $value !== '');
        $person['metadata'] = ['sources' => [$source]];

        $response = $this->request('PATCH', '/'.$current->resourceName.':updateContact', [
            'updatePersonFields' => implode(',', $fields),
            'personFields' => self::READ_FIELDS,
        ], $person);

        return GooglePerson::fromApi($response->json());
    }

    public static function isResourceName(string $resourceName): bool
    {
        return preg_match('#^people/[A-Za-z0-9_-]+$#', $resourceName) === 1;
    }

    private function assertResourceName(string $resourceName): void
    {
        if (! self::isResourceName($resourceName)) {
            throw new GooglePeopleException('bad_request');
        }
    }

    /**
     * @param  array<string, mixed>|string  $query
     * @param  array<string, mixed>|null  $body
     */
    private function request(string $method, string $path, array|string $query, ?array $body = null, int $attempt = 1): Response
    {
        $isRead = $method === 'GET';

        $this->assertTimeLeft(self::TIMEOUT_SECONDS, 'unavailable');

        $options = ['query' => $query];

        if ($body !== null) {
            $options['json'] = $body === [] ? (object) [] : $body;
        }

        try {
            $response = Http::withToken($this->accessToken)->acceptJson()->timeout(self::TIMEOUT_SECONDS)
                ->send($method, self::BASE.$path, $options);
        } catch (ConnectionException) {
            if (! $isRead || $attempt >= self::MAX_ATTEMPTS) {
                throw new GooglePeopleException('unavailable');
            }

            $this->backoff($attempt);

            return $this->request($method, $path, $query, $body, $attempt + 1);
        }

        if ($response->successful()) {
            return $response;
        }

        if ($this->shouldRetry($response, $isRead) && $attempt < self::MAX_ATTEMPTS) {
            $this->wait($response, $attempt);

            return $this->request($method, $path, $query, $body, $attempt + 1);
        }

        throw GooglePeopleException::fromResponse($response);
    }

    private function shouldRetry(Response $response, bool $isRead): bool
    {
        return $response->status() === 429 || ($isRead && $response->serverError());
    }

    private function wait(Response $response, int $attempt): void
    {
        $retryAfter = $response->header('Retry-After');
        $rateLimited = $response->status() === 429;

        if ($rateLimited && ctype_digit($retryAfter) && $retryAfter > 0) {
            $this->pause(min((int) $retryAfter, self::MAX_BACKOFF_SECONDS), 'rate_limited', self::NO_JITTER_MS);

            return;
        }

        $this->backoff($attempt, $rateLimited ? 'rate_limited' : 'unavailable');
    }

    /** 1, 2, 4 s (no máximo 30) mais até 250 ms de variação, para duas filas não baterem juntas. */
    private function backoff(int $attempt, string $reason = 'unavailable'): void
    {
        $this->pause(min(self::MAX_BACKOFF_SECONDS, 2 ** ($attempt - 1)), $reason, random_int(self::JITTER_MIN_MS, self::JITTER_MAX_MS));
    }

    /** Desiste com o motivo dado se o próximo passo (chamada ou espera) passaria do prazo do envio. */
    private function assertTimeLeft(int $seconds, string $reason): void
    {
        if ($this->deadline !== null && now()->addSeconds($seconds)->greaterThan($this->deadline)) {
            throw new GooglePeopleException($reason);
        }
    }

    /**
     * Espera, dentro de um orçamento por envio: o job tem tempo limite e, se estourar, o Laravel derruba o processo da fila.
     * Sem orçamento para esperar, desiste com o motivo da falha; a varredura reenvia depois.
     */
    private function pause(int $seconds, string $reason, int $jitterMs): void
    {
        $this->assertTimeLeft($seconds, $reason);

        if ($this->waitedSeconds + $seconds > self::MAX_TOTAL_WAIT_SECONDS) {
            throw new GooglePeopleException($reason);
        }

        $this->waitedSeconds += $seconds;
        Sleep::for($seconds)->seconds()->and($jitterMs)->milliseconds();
    }
}
