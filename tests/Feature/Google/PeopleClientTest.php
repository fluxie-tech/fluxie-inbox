<?php

namespace Tests\Feature\Google;

use App\Services\Google\GoogleAgenda;
use App\Services\Google\GooglePeopleException;
use App\Services\Google\GooglePerson;
use App\Services\Google\PeopleClient;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_keys;
use function array_map;
use function count;
use function mb_check_encoding;
use function mb_strlen;
use function parse_str;
use function parse_url;
use function range;
use function round;
use function str_contains;
use function str_repeat;
use function str_starts_with;
use function urldecode;

class PeopleClientTest extends TestCase
{
    private const BASE = 'https://people.googleapis.com/v1';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    private function client(): PeopleClient
    {
        return new PeopleClient('tok-123', 'fluxie@gmail.com');
    }

    /** @return array<string, mixed> */
    private function person(string $name = 'people/c1', string $etag = 'E1'): array
    {
        return [
            'resourceName' => $name,
            'etag' => 'top-'.$etag,
            'metadata' => ['sources' => [['type' => 'CONTACT', 'id' => 'c1', 'etag' => $etag]]],
            'phoneNumbers' => [['value' => '+55 16 99752-4950', 'canonicalForm' => '+5516997524950']],
            'emailAddresses' => [['value' => 'a@b.com']],
        ];
    }

    private function failsWith(string $code, callable $call): void
    {
        try {
            $call();
            $this->fail('Deveria lançar GooglePeopleException('.$code.').');
        } catch (GooglePeopleException $e) {
            $this->assertSame($code, $e->reason);
        }
    }

    public function test_create_contact_envia_post_com_bearer_e_devolve_a_pessoa(): void
    {
        Http::fake([self::BASE.'/people:createContact*' => Http::response($this->person(), 200)]);

        $created = $this->client()->createContact(['names' => [['unstructuredName' => 'Maria']]]);

        $this->assertEquals(new GooglePerson('people/c1', 'E1', ['+5516997524950'], ['a@b.com'], ['CONTACT'], 'c1', [['value' => '+55 16 99752-4950']], new GoogleAgenda(email: 'a@b.com', entries: ['emailAddresses' => [['value' => 'a@b.com']]])), $created);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_starts_with($r->url(), self::BASE.'/people:createContact')
            && $r->hasHeader('Authorization', 'Bearer tok-123')
            && $r['names'][0]['unstructuredName'] === 'Maria');
    }

    public function test_update_contact_usa_patch_com_mascara_e_etag(): void
    {
        Http::fake(['*' => Http::response($this->person('people/c1', 'E2'), 200)]);
        $current = new GooglePerson('people/c1', 'E1', [], [], ['CONTACT'], 'c1');

        $updated = $this->client()->updateContact($current, ['names' => [['unstructuredName' => 'Maria']]], ['names', 'phoneNumbers']);

        $this->assertSame('E2', $updated->etag);
        Http::assertSent(function (Request $r) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $query);

            return $r->method() === 'PATCH'
                && str_starts_with($r->url(), self::BASE.'/people/c1:updateContact')
                && $query['updatePersonFields'] === 'names,phoneNumbers'
                && $r['metadata']['sources'] === [['type' => 'CONTACT', 'id' => 'c1', 'etag' => 'E1']];
        });
    }

    public function test_update_contact_sem_id_da_fonte_nao_manda_id_vazio(): void
    {
        Http::fake(['*' => Http::response($this->person('people/c1', 'E2'), 200)]);

        $this->client()->updateContact(new GooglePerson('people/c1', 'E1', [], []), ['names' => [['unstructuredName' => 'Maria']]], ['names']);

        Http::assertSent(fn (Request $r) => $r['metadata']['sources'] === [['type' => 'CONTACT', 'etag' => 'E1']]);
    }

    public function test_etag_e_id_vem_so_da_fonte_contact_e_nunca_do_topo_da_pessoa(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['resourceName' => 'people/c1', 'etag' => 'so-do-topo', 'metadata' => ['sources' => [['type' => 'PROFILE', 'id' => 'p9', 'etag' => 'P']]]], 200)
            ->push($this->person('people/c1', 'E7'), 200)]);

        $semFonte = $this->client()->getContact('people/c1');
        $this->assertSame('', $semFonte?->etag, 'o etag do topo é de outro recurso: não serve para atualizar');
        $this->assertSame('', $semFonte->sourceId);
        $this->assertSame(['PROFILE'], $semFonte->sources);

        $comFonte = $this->client()->getContact('people/c1');
        $this->assertSame('E7', $comFonte?->etag);
        $this->assertSame('c1', $comFonte->sourceId);
    }

    public function test_get_contact_devolve_null_quando_nao_existe(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND']], 404)]);

        $this->assertNull($this->client()->getContact('people/c999'));
    }

    public function test_get_contact_le_a_pessoa(): void
    {
        Http::fake(['*' => Http::response($this->person(), 200)]);

        $this->assertSame('people/c1', $this->client()->getContact('people/c1')?->resourceName);
    }

    public function test_search_contacts_aquece_uma_vez_e_devolve_os_resultados(): void
    {
        Http::fake(['*' => Http::response(['results' => [['person' => $this->person()]]], 200)]);
        $client = $this->client();

        $first = $client->searchContacts('+5516997524950');
        $client->searchContacts('a@b.com');

        $this->assertSame('people/c1', $first[0]->resourceName);
        $queries = Http::recorded()->map(function (array $pair): string {
            parse_str((string) parse_url($pair[0]->url(), PHP_URL_QUERY), $query);

            return (string) ($query['query'] ?? '?');
        })->all();
        $this->assertSame(['', '+5516997524950', 'a@b.com'], $queries, 'aquecimento com query vazia, uma única vez');
        Sleep::assertSequence([Sleep::for(3)->seconds()]);
    }

    public function test_o_aquecimento_vale_por_conta_a_cada_10_minutos_em_qualquer_instancia(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        $this->client()->searchContacts('a');
        $this->client()->searchContacts('b');
        $this->assertCount(3, Http::recorded());

        Cache::forget('google:warmup:fluxie@gmail.com');
        $this->client()->searchContacts('c');
        $this->assertCount(5, Http::recorded());
        Sleep::assertSequence([Sleep::for(3)->seconds(), Sleep::for(3)->seconds()]);
    }

    public function test_batch_get_monta_a_url_sem_colchetes_e_separa_404_e_erro(): void
    {
        Http::fake(['*' => Http::response(['responses' => [
            ['status' => [], 'requestedResourceName' => 'people/c1', 'person' => $this->person('people/c9')],
            ['status' => ['code' => 5], 'requestedResourceName' => 'people/c2'],
            ['status' => ['code' => 13], 'requestedResourceName' => 'people/c3'],
        ]], 200)]);

        $result = $this->client()->batchGet(['people/c1', 'people/c2', 'people/c3']);

        $this->assertSame(['people/c1', 'people/c2'], array_keys($result));
        $this->assertSame('people/c9', $result['people/c1']?->resourceName);
        $this->assertNull($result['people/c2']);
        Http::assertSent(function (Request $r) {
            $query = (string) parse_url($r->url(), PHP_URL_QUERY);

            return str_starts_with($r->url(), self::BASE.'/people:batchGet?')
                && str_contains($query, 'resourceNames=people%2Fc1&resourceNames=people%2Fc2&resourceNames=people%2Fc3')
                && ! str_contains($query, '%5B')
                && str_contains($query, 'personFields=names%2CphoneNumbers%2CemailAddresses%2Corganizations%2Caddresses%2Cbiographies%2Cbirthdays%2Curls%2Cmetadata');
        });
    }

    public function test_batch_get_aceita_o_formato_antigo_com_http_status_code(): void
    {
        Http::fake(['*' => Http::response(['responses' => [
            ['httpStatusCode' => 200, 'requestedResourceName' => 'people/c1', 'person' => $this->person()],
            ['httpStatusCode' => 404, 'requestedResourceName' => 'people/c2'],
            ['httpStatusCode' => 500, 'requestedResourceName' => 'people/c3'],
        ]], 200)]);

        $result = $this->client()->batchGet(['people/c1', 'people/c2', 'people/c3']);

        $this->assertSame(['people/c1', 'people/c2'], array_keys($result));
        $this->assertSame('people/c1', $result['people/c1']?->resourceName);
        $this->assertNull($result['people/c2']);
    }

    public function test_batch_get_lista_vazia_nao_chama_a_rede(): void
    {
        Http::fake();

        $this->assertSame([], $this->client()->batchGet([]));
        Http::assertNothingSent();
    }

    public function test_batch_get_pessoa_invalida_vira_null_e_o_lote_segue(): void
    {
        Http::fake(['*' => Http::response(['responses' => [
            ['status' => [], 'requestedResourceName' => 'people/c1', 'person' => ['etag' => 'x']],
            ['status' => [], 'requestedResourceName' => 'people/c2', 'person' => $this->person('people/c2')],
        ]], 200)]);

        $found = $this->client()->batchGet(['people/c1', 'people/c2']);

        $this->assertNull($found['people/c1']);
        $this->assertSame('people/c2', $found['people/c2']?->resourceName);
    }

    public function test_search_contacts_pede_os_campos_novos(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        $this->client()->searchContacts('x');

        Http::assertSent(fn (Request $r) => str_contains(urldecode($r->url()), 'readMask=names,phoneNumbers,emailAddresses,organizations,addresses,biographies,birthdays,urls,metadata') && str_contains($r->url(), 'query=x'));
    }

    public function test_batch_get_recusa_nome_invalido_e_mais_de_200(): void
    {
        Http::fake();

        $this->failsWith('bad_request', fn () => $this->client()->batchGet(['people/c1', 'x/../y']));
        $this->failsWith('bad_request', fn () => $this->client()->batchGet(array_map(fn (int $i): string => 'people/c'.$i, range(1, 201))));
        Http::assertNothingSent();
    }

    public function test_get_contact_pede_os_campos_novos(): void
    {
        Http::fake(['*' => Http::response($this->person(), 200)]);

        $this->client()->getContact('people/c1');

        Http::assertSent(fn (Request $r) => str_contains(urldecode($r->url()), 'personFields=names,phoneNumbers,emailAddresses,organizations,addresses,biographies,birthdays,urls,metadata'));
    }

    public function test_search_sem_resultado_devolve_lista_vazia(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        $this->assertSame([], $this->client()->searchContacts('x'));
    }

    /** @param  array<string, mixed>  $error */
    #[DataProvider('erros')]
    public function test_erro_do_google_vira_o_motivo_da_excecao(int $status, array $error, string $reason, bool $update = false): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => $status] + $error], $status)]);

        $this->failsWith($reason, fn () => $update
            ? $this->client()->updateContact(new GooglePerson('people/c1', 'E1', [], []), [], ['names'])
            : $this->client()->createContact([]));
    }

    /** @return array<string, array{int, array<string, mixed>, string, 3?: bool}> */
    public static function erros(): array
    {
        return [
            'etag velho vira conflict' => [400, ['status' => 'FAILED_PRECONDITION', 'message' => 'etag'], 'conflict', true],
            'outros 400 viram bad_request' => [400, ['status' => 'INVALID_ARGUMENT'], 'bad_request'],
            '401 vira unauthorized' => [401, ['status' => 'UNAUTHENTICATED'], 'unauthorized'],
            '403 com serviço desligado vira api_disabled' => [403, ['status' => 'PERMISSION_DENIED', 'details' => [['reason' => 'SERVICE_DISABLED']]], 'api_disabled'],
            '403 por escopo insuficiente vira insufficient_scope' => [403, ['status' => 'PERMISSION_DENIED', 'details' => [['reason' => 'ACCESS_TOKEN_SCOPE_INSUFFICIENT']]], 'insufficient_scope'],
            '403 comum vira forbidden' => [403, ['status' => 'PERMISSION_DENIED'], 'forbidden'],
            '403 do formato antigo (errors) vira insufficient_scope' => [403, ['errors' => [['reason' => 'insufficientPermissions']]], 'insufficient_scope'],
            '403 ignora itens que não são lista de campos' => [403, ['details' => ['texto', ['reason' => 'SERVICE_DISABLED']]], 'api_disabled'],
        ];
    }

    public function test_a_excecao_guarda_o_motivo_do_google_so_em_detail_e_nunca_na_mensagem(): void
    {
        Http::fake(['*' => Http::response(['error' => [
            'code' => 400,
            'status' => 'INVALID_ARGUMENT',
            'message' => "Invalid value at 'person.addresses[0]'",
            'details' => [['@type' => 'type.googleapis.com/google.rpc.BadRequest', 'fieldViolations' => [['field' => 'person.addresses[0].formattedValue', 'description' => 'newline not allowed']]]],
        ]], 400)]);

        try {
            $this->client()->createContact([]);
            $this->fail('devia lançar GooglePeopleException');
        } catch (GooglePeopleException $e) {
            $this->assertSame(400, $e->httpStatus);
            $this->assertStringContainsString('INVALID_ARGUMENT', (string) $e->detail);
            $this->assertStringContainsString("person.addresses[0]'", (string) $e->detail);
            $this->assertStringContainsString('person.addresses[0].formattedValue (newline not allowed)', (string) $e->detail);
            $this->assertSame('People API: bad_request (HTTP 400)', $e->getMessage());
        }
    }

    public function test_resposta_sem_corpo_nao_tem_detalhe(): void
    {
        Http::fake(['*' => Http::response('', 500)]);

        try {
            $this->client()->getContact('people/c1');
            $this->fail('devia lançar GooglePeopleException');
        } catch (GooglePeopleException $e) {
            $this->assertNull($e->detail);
        }
    }

    public function test_detalhe_muito_longo_e_cortado(): void
    {
        Http::fake(['*' => Http::response(['error' => ['status' => 'INVALID_ARGUMENT', 'message' => str_repeat('x', 2000)]], 400)]);

        try {
            $this->client()->createContact([]);
            $this->fail('devia lançar GooglePeopleException');
        } catch (GooglePeopleException $e) {
            $this->assertLessThanOrEqual(500, mb_strlen((string) $e->detail));
        }
    }

    public function test_429_com_retry_after_espera_e_repete(): void
    {
        Http::fake(['*' => Http::sequence()->push('', 429, ['Retry-After' => '2'])->push($this->person(), 200)]);

        $created = $this->client()->createContact([]);

        $this->assertSame('people/c1', $created->resourceName);
        Sleep::assertSequence([Sleep::for(2)->seconds()]);
        Http::assertSentCount(2);
    }

    public function test_429_persistente_desiste_depois_de_4_tentativas(): void
    {
        Http::fake(['*' => Http::response('', 429)]);

        $this->failsWith('rate_limited', fn () => $this->client()->createContact([]));

        Http::assertSentCount(4);
    }

    public function test_esperas_longas_estouram_o_orcamento_e_desistem_antes_do_timeout_do_job(): void
    {
        Http::fake(['*' => Http::response('', 429, ['Retry-After' => '30'])]);

        $this->failsWith('rate_limited', fn () => $this->client()->createContact([]));

        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_503_em_get_repete(): void
    {
        Http::fake(['*' => Http::sequence()->push('', 503)->push($this->person(), 200)]);

        $this->assertSame('people/c1', $this->client()->getContact('people/c1')?->resourceName);
        Http::assertSentCount(2);
    }

    public function test_503_em_post_nao_repete(): void
    {
        Http::fake(['*' => Http::response('', 503)]);

        $this->failsWith('unavailable', fn () => $this->client()->createContact([]));

        Http::assertSentCount(1);
    }

    public function test_resposta_sem_resource_name_e_invalida(): void
    {
        Http::fake(['*' => Http::response(['foo' => 'bar'], 200)]);

        $this->failsWith('invalid_response', fn () => $this->client()->createContact([]));
    }

    private function assertSleptSeconds(int ...$seconds): void
    {
        Sleep::assertSleptTimes(count($seconds));

        foreach ($seconds as $s) {
            Sleep::assertSlept(fn (CarbonInterval $d): bool => $d->totalMilliseconds >= $s * 1000 && $d->totalMilliseconds <= $s * 1000 + 250);
        }
    }

    private function assertSleptExactly(int $seconds): void
    {
        Sleep::assertSleptTimes(1);
        Sleep::assertSlept(fn (CarbonInterval $d): bool => (int) round($d->totalMilliseconds) === $seconds * 1000 && $d->totalMilliseconds === (float) ($seconds * 1000));
    }

    /** @param  array<string, mixed>  $error */
    private function detailOf(array $error): ?string
    {
        Http::fake(['*' => Http::response(['error' => $error], 400)]);

        try {
            $this->client()->createContact([]);
        } catch (GooglePeopleException $e) {
            return $e->detail;
        }

        $this->fail('Deveria lançar GooglePeopleException.');
    }

    public function test_detalhe_junta_status_mensagem_e_todos_os_campos_recusados(): void
    {
        $detail = $this->detailOf([
            'status' => 'INVALID_ARGUMENT',
            'message' => 'bad',
            'details' => [
                ['fieldViolations' => [['field' => 'a', 'description' => 'd1'], ['field' => 'b'], 'texto', ['description' => 'sem campo']]],
                'texto',
                ['fieldViolations' => 'nao e lista'],
            ],
        ]);

        $this->assertSame('INVALID_ARGUMENT: bad [campos: a (d1); b]', $detail);
    }

    /** @return array<string, array{array<string, mixed>, ?string}> */
    public static function detalhesSemTexto(): array
    {
        return [
            'só mensagem' => [['message' => 'boom'], 'boom'],
            'mensagem que não é texto' => [['status' => 'X', 'message' => 123], 'X'],
            'nada em texto' => [['message' => 123], null],
        ];
    }

    /** @param  array<string, mixed>  $error */
    #[DataProvider('detalhesSemTexto')]
    public function test_detalhe_ignora_status_e_mensagem_que_nao_sao_texto(array $error, ?string $expected): void
    {
        $this->assertSame($expected, $this->detailOf($error));
    }

    public function test_detalhe_e_cortado_em_500_caracteres_e_nao_parte_letra_acentuada(): void
    {
        $detail = (string) $this->detailOf(['message' => str_repeat('é', 600)]);

        $this->assertSame(500, mb_strlen($detail));
        $this->assertTrue(mb_check_encoding($detail, 'UTF-8'));
    }

    public function test_a_busca_pede_10_resultados_no_aquecimento_e_na_busca(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        $this->client()->searchContacts('x');

        $sizes = Http::recorded()->map(function (array $pair): string {
            parse_str((string) parse_url($pair[0]->url(), PHP_URL_QUERY), $query);

            return (string) $query['pageSize'];
        })->all();
        $this->assertSame(['10', '10'], $sizes);
    }

    public function test_a_busca_devolve_so_os_resultados_com_pessoa(): void
    {
        Http::fake(['*' => Http::response(['results' => [['sem' => 'pessoa'], ['person' => $this->person('people/c1')], ['person' => $this->person('people/c2')]]], 200)]);

        $found = $this->client()->searchContacts('x');

        $this->assertSame(['people/c1', 'people/c2'], array_map(fn (GooglePerson $p): string => $p->resourceName, $found));
    }

    public function test_create_contact_pede_os_campos_de_volta_e_manda_corpo_vazio_como_objeto(): void
    {
        Http::fake(['*' => Http::response($this->person(), 200)]);

        $this->client()->createContact([]);

        Http::assertSent(fn (Request $r) => str_contains(urldecode($r->url()), 'personFields=names,phoneNumbers,emailAddresses,organizations,addresses,biographies,birthdays,urls,metadata')
            && $r->body() === '{}');
    }

    /** @return array<string, array{string, bool}> */
    public static function nomes(): array
    {
        return [
            'válido' => ['people/c1_x-9', true],
            'com sufixo' => ['people/c1/x', false],
            'com prefixo' => ['x/people/c1', false],
            'sem id' => ['people/', false],
            'outro recurso' => ['otherContacts/c1', false],
        ];
    }

    #[DataProvider('nomes')]
    public function test_nome_de_recurso_valido(string $name, bool $valid): void
    {
        $this->assertSame($valid, PeopleClient::isResourceName($name));
    }

    public function test_leitura_repete_a_queda_de_rede_com_espera_de_1_2_e_4_segundos_e_desiste_na_quarta(): void
    {
        $calls = 0;
        Http::fake(['*' => function () use (&$calls): never {
            $calls++;

            throw new ConnectionException('fora');
        }]);

        $this->failsWith('unavailable', fn () => $this->client()->getContact('people/c1'));

        $this->assertSame(4, $calls);
        $this->assertSleptSeconds(1, 2, 4);
    }

    public function test_leitura_segue_depois_de_uma_queda_de_rede(): void
    {
        Http::fake(['*' => Http::sequence()->pushFailedConnection()->push($this->person(), 200)]);

        $this->assertSame('people/c1', $this->client()->getContact('people/c1')?->resourceName);
        $this->assertSleptSeconds(1);
    }

    public function test_escrita_nao_repete_a_queda_de_rede(): void
    {
        $calls = 0;
        Http::fake(['*' => function () use (&$calls): never {
            $calls++;

            throw new ConnectionException('fora');
        }]);

        $this->failsWith('unavailable', fn () => $this->client()->createContact([]));

        $this->assertSame(1, $calls);
        Sleep::assertNeverSlept();
    }

    public function test_5xx_em_leitura_recua_1_2_e_4_segundos(): void
    {
        Http::fake(['*' => Http::sequence()->push('', 503)->push('', 503)->push('', 503)->push($this->person(), 200)]);

        $this->client()->getContact('people/c1');

        $this->assertSleptSeconds(1, 2, 4);
    }

    /** @return array<string, array{string, int}> */
    public static function retryAfterValidos(): array
    {
        return ['ao segundo' => ['2', 2], 'limitado a 30' => ['99', 30]];
    }

    #[DataProvider('retryAfterValidos')]
    public function test_retry_after_e_respeitado_ao_segundo_e_limitado_a_30(string $header, int $seconds): void
    {
        Http::fake(['*' => Http::sequence()->push('', 429, ['Retry-After' => $header])->push($this->person(), 200)]);

        $this->client()->createContact([]);

        $this->assertSleptExactly($seconds);
    }

    /** @return array<string, array{int, array<string, string>}> */
    public static function esperasQueIgnoramRetryAfter(): array
    {
        return [
            '429 com Retry-After zero' => [429, ['Retry-After' => '0']],
            '429 com Retry-After que não é número' => [429, ['Retry-After' => 'amanha']],
            '503 com Retry-After' => [503, ['Retry-After' => '3']],
        ];
    }

    /** @param  array<string, string>  $headers */
    #[DataProvider('esperasQueIgnoramRetryAfter')]
    public function test_so_o_retry_after_positivo_de_429_vale_senao_recua_exponencial(int $status, array $headers): void
    {
        Http::fake(['*' => Http::sequence()->push('', $status, $headers)->push($this->person(), 200)]);

        $this->client()->getContact('people/c1');

        $this->assertSleptSeconds(1);
    }

    public function test_esperas_somadas_acima_de_30_segundos_desistem_sem_a_terceira_espera(): void
    {
        Http::fake(['*' => Http::response('', 429, ['Retry-After' => '12'])]);

        $this->failsWith('rate_limited', fn () => $this->client()->createContact([]));

        Http::assertSentCount(3);
        Sleep::assertSleptTimes(2);
    }

    public function test_orcamento_estourado_em_429_sem_retry_after_desiste_como_rate_limited(): void
    {
        Http::fake(['*' => Http::sequence()->push('', 429, ['Retry-After' => '25'])->push('', 429)->push('', 429)->push($this->person(), 200)]);

        $this->failsWith('rate_limited', fn () => $this->client()->createContact([]));

        Http::assertSentCount(3);
    }

    public function test_orcamento_estourado_em_5xx_desiste_como_unavailable(): void
    {
        Http::fake(['*' => Http::sequence()->push('', 429, ['Retry-After' => '28'])->push('', 503)->push('', 503)->push($this->person(), 200)]);

        $this->failsWith('unavailable', fn () => $this->client()->getContact('people/c1'));

        Http::assertSentCount(3);
    }

    public function test_espera_que_passa_do_prazo_do_envio_desiste_sem_dormir(): void
    {
        $this->freezeTime();
        Http::fake(['*' => Http::sequence()->push('', 429, ['Retry-After' => '20'])->push($this->person(), 200)]);

        $this->failsWith('rate_limited', fn () => (new PeopleClient('tok-123', 'fluxie@gmail.com', now()->addSeconds(15)))->createContact([]));

        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
    }

    public function test_resource_name_fora_do_padrao_nao_chama_a_rede(): void
    {
        Http::fake();

        $this->failsWith('bad_request', fn () => $this->client()->getContact('people/../me'));
        $this->failsWith('bad_request', fn () => $this->client()->updateContact(new GooglePerson('otherContacts/c1', 'E', [], []), [], ['names']));

        Http::assertNothingSent();
    }
}
