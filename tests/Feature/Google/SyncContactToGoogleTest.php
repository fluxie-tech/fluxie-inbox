<?php

namespace Tests\Feature\Google;

use App\Enums\GoogleConnectionStatus;
use App\Models\Contact;
use App\Models\GoogleConnection;
use App\Services\Google\ContactToPerson;
use App\Services\Google\SyncContactToGoogle;
use App\Settings\GoogleSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class SyncContactToGoogleTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+5516997524950';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        config(['services.google' => ['client_id' => 'cid', 'client_secret' => 'secret', 'redirect' => 'http://localhost/cb']]);
    }

    private function connect(GoogleConnectionStatus $status = GoogleConnectionStatus::CONNECTED): void
    {
        GoogleConnection::query()->create([
            'account_email' => 'fluxie@gmail.com', 'access_token' => 'tok', 'refresh_token' => 'ref',
            'expires_at' => now()->addHour(), 'status' => $status, 'connected_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function person(string $name, string $etag, string $phone = self::PHONE, string $email = ''): array
    {
        return [
            'resourceName' => $name,
            'metadata' => ['sources' => [['type' => 'CONTACT', 'etag' => $etag]]],
            'phoneNumbers' => [['value' => $phone, 'canonicalForm' => $phone]],
            'emailAddresses' => $email === '' ? [] : [['value' => $email]],
        ];
    }

    /**
     * @param  array<string, mixed>  $options  search (consulta => pessoas), create, get, patch (fila de respostas)
     */
    private function fakeGoogle(array $options = []): void
    {
        $patch = $options['patch'] ?? [Http::response($this->person('people/c1', 'E2'), 200)];
        $get = $options['get'] ?? null; // uma resposta fixa, ou uma fila (lista) para leituras seguidas diferentes

        Http::fake(function (Request $request) use (&$patch, &$get, $options) {
            $url = $request->url();

            if (str_contains($url, ':searchContacts')) {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                $people = $options['search'][$query['query']] ?? [];

                return Http::response(['results' => array_map(fn (array $person): array => ['person' => $person], $people)], 200);
            }

            if (str_contains($url, ':createContact')) {
                return $options['create'] ?? Http::response($this->person('people/c9', 'E9'), 200);
            }

            if (str_contains($url, ':updateContact')) {
                return array_shift($patch) ?? Http::response('', 500);
            }

            return is_array($get) ? (array_shift($get) ?? Http::response('', 500)) : ($get ?? Http::response($this->person('people/c1', 'E1'), 200));
        });
    }

    private function contact(array $attributes = []): Contact
    {
        return Contact::factory()->edited()->create(array_replace(['wa_id' => '5516997524950@c.us', 'name' => 'Maria Silva'], $attributes));
    }

    private function sync(Contact $contact): string
    {
        return app(SyncContactToGoogle::class)($contact);
    }

    /** @return list<Request> */
    private function sent(string $needle, ?string $method = null): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), $needle) && ($method === null || $r->method() === $method))
            ->map(fn (array $pair): Request => $pair[0])->values()->all();
    }

    public function test_inelegivel_conectado_registra_a_tentativa_mas_a_chave_desligada_nao(): void
    {
        $this->connect();
        Http::fake();
        $stuck = $this->contact(['wa_id' => null, 'lid' => '1@lid']);
        Contact::query()->whereKey($stuck->id)->toBase()->update(['updated_at' => now()->subDay()]);
        $stuckUpdatedAt = $stuck->fresh()?->updated_at;
        $off = $this->auto();

        $this->assertSame('skipped', $this->sync($stuck));
        $this->assertSame('skipped', $this->sync($off));

        $this->assertNotNull($stuck->fresh()?->google_attempted_at);
        $this->assertEquals($stuckUpdatedAt, $stuck->fresh()?->updated_at, 'registrar a tentativa não mexe no updated_at');
        $this->assertNull($off->fresh()?->google_attempted_at);
    }

    public function test_pula_sem_conexao_sem_edicao_ou_sem_como_ser_achado(): void
    {
        Http::fake();
        $edited = $this->contact();
        $this->assertSame('skipped', $this->sync($edited), 'sem conexão');

        $this->connect();
        $this->assertSame('skipped', $this->sync(Contact::factory()->create()), 'nunca editado');
        $this->assertSame('skipped', $this->sync($this->contact(['wa_id' => null, 'lid' => '1@lid'])), 'só LID e sem e-mail');

        Http::assertNothingSent();
        $this->assertNull($edited->fresh()?->google_attempted_at);
    }

    public function test_cria_quando_a_busca_nao_acha_buscando_por_telefone_e_por_email(): void
    {
        $this->connect();
        $this->fakeGoogle();
        $contact = $this->contact(['email' => 'maria@silva.com.br']);

        $this->assertSame('created', $this->sync($contact));

        $queries = array_map(function (Request $r): string {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return (string) $q['query'];
        }, $this->sent(':searchContacts'));
        $this->assertSame(['', self::PHONE, '16997524950', '97524950', 'maria@silva.com.br'], $queries);
        $this->assertCount(1, $this->sent(':createContact'));
        $fresh = $contact->fresh();
        $this->assertSame('people/c9', $fresh?->google_resource_name);
        $this->assertSame('E9', $fresh?->google_etag);
        $this->assertNotNull($fresh?->google_synced_at);
        $this->assertNotNull($fresh?->google_attempted_at);
        $this->assertNull($fresh?->google_error);
        $this->assertSame(64, strlen((string) $fresh?->google_payload_hash));
    }

    /** @param array<string, mixed> $attributes */
    private function auto(array $attributes = []): Contact
    {
        $contact = Contact::factory()->create(array_replace(['wa_id' => '5516997524950@c.us', 'name' => 'Maria Silva', 'email' => 'maria@silva.com.br', 'company' => 'Acme'], $attributes));
        $contact->forceFill(['google_auto_at' => now()])->save();

        return $contact;
    }

    public function test_automatico_novo_cria_so_com_nome_e_telefone(): void
    {
        $this->connect();
        $this->fakeGoogle();
        GoogleSettings::setAutoCreate(true);
        $contact = $this->auto();

        $this->assertSame('created', $this->sync($contact));

        $create = $this->sent(':createContact', 'POST');
        $this->assertCount(1, $create);
        $this->assertSame(['names', 'phoneNumbers'], array_keys($create[0]->data()));
        $fresh = $contact->fresh();
        $this->assertSame('people/c9', $fresh?->google_resource_name);
        $this->assertSame(64, strlen((string) $fresh?->google_payload_hash));
    }

    public function test_automatico_com_telefone_ja_no_google_so_liga_sem_atualizar(): void
    {
        $this->connect();
        $this->fakeGoogle(['search' => [self::PHONE => [$this->person('people/c1', 'E1')]]]);
        GoogleSettings::setAutoCreate(true);
        $contact = $this->auto();

        $this->assertSame('linked', $this->sync($contact));

        $this->assertCount(0, $this->sent(':updateContact'));
        $this->assertCount(0, $this->sent(':createContact'));
        $fresh = $contact->fresh();
        $this->assertSame('people/c1', $fresh?->google_resource_name);
        $this->assertSame('E1', $fresh?->google_etag);
        $this->assertNotNull($fresh?->google_synced_at);
        $this->assertNull($fresh?->google_payload_hash);
    }

    public function test_chave_desligada_pula_o_automatico_e_nao_chama_o_google(): void
    {
        $this->connect();
        Http::fake();

        $this->assertSame('skipped', $this->sync($this->auto()));

        Http::assertNothingSent();
    }

    public function test_depois_de_ligado_a_edicao_manual_do_automatico_ligado_e_enviada(): void
    {
        $this->connect();
        $this->fakeGoogle(['search' => [self::PHONE => [$this->person('people/c1', 'E1')]]]);
        GoogleSettings::setAutoCreate(true);
        $contact = $this->auto();
        $this->assertSame('linked', $this->sync($contact));
        $contact = $contact->fresh();
        $this->assertInstanceOf(Contact::class, $contact);
        $contact->forceFill(['edited_at' => now(), 'name' => 'Maria S.', 'email' => null, 'company' => null])->save();

        $this->assertSame('updated', $this->sync($contact->fresh() ?? $contact));

        $patch = $this->sent(':updateContact', 'PATCH');
        $this->assertCount(1, $patch);
        parse_str((string) parse_url($patch[0]->url(), PHP_URL_QUERY), $query);
        $this->assertSame('names,phoneNumbers', $query['updatePersonFields'], 'só ligado, sem PATCH antes: o que o app não tem o Google mantém');
    }

    public function test_automatico_que_foi_editado_antes_do_primeiro_envio_segue_o_caminho_editado(): void
    {
        $this->connect();
        $this->fakeGoogle(['search' => [self::PHONE => [$this->person('people/c1', 'E1')]]]);
        GoogleSettings::setAutoCreate(true);
        $contact = $this->auto();
        $contact->forceFill(['edited_at' => now()])->save();

        $this->assertSame('updated', $this->sync($contact));

        $patch = $this->sent(':updateContact', 'PATCH');
        $this->assertCount(1, $patch);
        $this->assertSame('Acme', $patch[0]->data()['organizations'][0]['name']);
    }

    /** @return array<string, mixed> o contato do Google com o cadastro completo (2 e-mails, 2 endereços, aniversário sem ano) */
    private function rich(): array
    {
        $meta = ['metadata' => ['source' => ['type' => 'CONTACT']]];

        return array_merge($this->person('people/c1', 'E1'), [
            'names' => [['displayName' => 'Maria do Google'] + $meta],
            'emailAddresses' => [['value' => 'maria@google.com'] + $meta, ['value' => 'outro@google.com'] + $meta],
            'organizations' => [['name' => 'Acme Google', 'title' => 'Gerente'] + $meta],
            'addresses' => [['formattedValue' => 'Rua A, 1'] + $meta, ['formattedValue' => 'Rua B, 2'] + $meta],
            'birthdays' => [['date' => ['month' => 5, 'day' => 10]] + $meta],
            'urls' => [['value' => 'https://a.com'] + $meta, ['value' => 'https://b.com'] + $meta],
        ]);
    }

    private function fakeRich(): void
    {
        $this->fakeGoogle(['search' => [self::PHONE => [$this->person('people/c1', 'E1')]], 'get' => Http::response($this->rich(), 200)]);
    }

    public function test_automatico_com_nome_achado_liga_traz_o_cadastro_e_nao_manda_nada(): void
    {
        $this->connect();
        $this->fakeRich();
        GoogleSettings::setAutoCreate(true);
        $contact = $this->auto(['email' => null, 'company' => null]);

        $this->assertSame('linked', $this->sync($contact));

        $this->assertCount(0, $this->sent(':updateContact'));
        $fresh = $contact->fresh();
        $this->assertSame('Maria do Google', $fresh?->name);
        $this->assertSame('google', $fresh?->name_source);
        $this->assertSame('maria@google.com', $fresh?->email);
        $this->assertSame('Acme Google', $fresh?->company);
        $this->assertNotNull($fresh?->google_pulled_at);
        $this->assertNull($fresh?->google_payload_hash);
    }

    public function test_automatico_sem_nome_achado_liga_e_ganha_o_nome(): void
    {
        $this->connect();
        $this->fakeRich();
        GoogleSettings::setAutoCreate(true);
        $contact = $this->auto(['name' => null, 'email' => null, 'company' => null, 'google_link_only' => true]);

        $this->assertSame('linked', $this->sync($contact));

        $this->assertSame('Maria do Google', $contact->fresh()?->name);
        $this->assertCount(0, $this->sent(':createContact'));
    }

    public function test_sem_nome_nao_achado_so_procurou_nunca_cria_nem_com_nome_gravado_depois(): void
    {
        $this->connect();
        $this->fakeGoogle();
        GoogleSettings::setAutoCreate(true);
        $contact = $this->auto(['name' => null, 'email' => null, 'company' => null, 'google_link_only' => true]);
        $contact->forceFill(['name' => 'Chegou Depois'])->save();

        $this->assertSame('not_found', $this->sync($contact));

        $this->assertCount(0, $this->sent(':createContact'));
        $fresh = $contact->fresh();
        $this->assertNull($fresh?->google_auto_at);
        $this->assertNotNull($fresh?->google_attempted_at);
        $this->assertNull($fresh?->google_resource_name);
        $this->assertFalse(Contact::query()->pendingGoogle()->whereKey($contact->id)->exists());
    }

    public function test_sem_nome_nao_achado_vai_ao_google_pela_regra_de_hoje_depois_de_editado(): void
    {
        $this->connect();
        $this->fakeGoogle();
        GoogleSettings::setAutoCreate(true);
        $contact = $this->auto(['name' => null, 'email' => null, 'company' => null, 'google_link_only' => true]);
        $this->sync($contact);
        $contact = $contact->fresh();
        $this->assertInstanceOf(Contact::class, $contact);
        $contact->forceFill(['edited_at' => now(), 'name' => 'Maria Silva'])->save();

        $this->assertSame('created', $this->sync($contact->fresh() ?? $contact));
    }

    public function test_criado_grava_google_pulled_at_e_mantem_o_nome(): void
    {
        $this->connect();
        $this->fakeGoogle();
        $contact = $this->contact();

        $this->assertSame('created', $this->sync($contact));

        $fresh = $contact->fresh();
        $this->assertNotNull($fresh?->google_pulled_at);
        $this->assertSame('Maria Silva', $fresh?->name);
    }

    public function test_adocao_de_editado_traz_antes_do_patch_e_grava_o_hash_do_enviado(): void
    {
        $this->connect();
        $this->fakeRich();
        GoogleSettings::setAutoCreate(true);
        $contact = $this->contact();

        $this->assertSame('updated', $this->sync($contact));

        $fresh = $contact->fresh();
        $this->assertInstanceOf(Contact::class, $fresh);
        $this->assertSame('Maria Silva', $fresh->name, 'editado: o nome do app fica');
        $this->assertSame('Acme Google', $fresh->company);
        $this->assertSame('maria@google.com', $fresh->email);
        $this->assertSame(app(ContactToPerson::class)->hash(app(ContactToPerson::class)->map($fresh)), $fresh->google_payload_hash);
        $patch = $this->sent(':updateContact', 'PATCH')[0];
        parse_str((string) parse_url($patch->url(), PHP_URL_QUERY), $query);
        $this->assertSame('names,phoneNumbers', $query['updatePersonFields'], 'o que veio do Google já é igual lá');
    }

    public function test_adocao_com_a_chave_desligada_nao_aplica_nada(): void
    {
        $this->connect();
        $this->fakeRich();
        GoogleSettings::setAutoCreate(false);
        $contact = $this->contact();

        $this->assertSame('updated', $this->sync($contact));

        $fresh = $contact->fresh();
        $this->assertNull($fresh?->email);
        $this->assertNull($fresh?->google_pulled_at);
    }

    public function test_depois_de_trazido_so_o_nome_editado_vai_no_patch(): void
    {
        $this->connect();
        $this->fakeRich();
        GoogleSettings::setAutoCreate(true);
        $contact = $this->auto(['email' => null, 'company' => null]);
        $this->assertSame('linked', $this->sync($contact));
        $contact = $contact->fresh();
        $this->assertInstanceOf(Contact::class, $contact);
        $contact->forceFill(['edited_at' => now(), 'name' => 'Maria S.'])->save();

        $this->assertSame('updated', $this->sync($contact->fresh() ?? $contact));

        $patch = $this->sent(':updateContact', 'PATCH');
        $this->assertCount(1, $patch);
        parse_str((string) parse_url($patch[0]->url(), PHP_URL_QUERY), $query);
        $this->assertSame('names,phoneNumbers', $query['updatePersonFields']);
        foreach (['emailAddresses', 'addresses', 'birthdays', 'urls', 'organizations', 'biographies'] as $field) {
            $this->assertArrayNotHasKey($field, $patch[0]->data());
        }
    }

    /** @return list<string> */
    private function mask(Request $patch): array
    {
        parse_str((string) parse_url($patch->url(), PHP_URL_QUERY), $query);

        return explode(',', (string) $query['updatePersonFields']);
    }

    public function test_segunda_edicao_so_do_nome_nao_leva_campos_que_o_app_nao_mudou(): void
    {
        $this->connect();
        $ok = Http::response($this->rich(), 200);
        $this->fakeGoogle(['search' => [self::PHONE => [$this->person('people/c1', 'E1')]], 'get' => Http::response($this->rich(), 200), 'patch' => [$ok, $ok]]);
        GoogleSettings::setAutoCreate(true);
        $contact = $this->auto(['email' => null, 'company' => null]);
        $this->sync($contact);

        foreach (['Maria S.', 'Maria T.'] as $name) {
            $contact = $contact->fresh();
            $this->assertInstanceOf(Contact::class, $contact);
            $contact->forceFill(['edited_at' => now(), 'name' => $name])->save();
            $this->assertSame('updated', $this->sync($contact->fresh() ?? $contact));
        }

        $patches = $this->sent(':updateContact', 'PATCH');
        $this->assertCount(2, $patches);
        $this->assertSame(['names', 'phoneNumbers'], $this->mask($patches[1]));
    }

    public function test_editar_o_endereco_soma_ao_que_o_google_tem_e_nenhum_some(): void
    {
        $this->connect();
        $this->fakeGoogle(['get' => Http::response($this->rich(), 200)]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo', 'name' => 'Maria do Google', 'address' => 'Rua C, 3']);

        $this->assertSame('updated', $this->sync($contact));

        $patch = $this->sent(':updateContact', 'PATCH')[0];
        $this->assertSame(['phoneNumbers', 'addresses'], array_values(array_intersect($this->mask($patch), ['phoneNumbers', 'addresses'])));
        $this->assertSame([['formattedValue' => 'Rua A, 1'], ['formattedValue' => 'Rua B, 2'], ['formattedValue' => 'Rua C, 3']], $patch->data()['addresses']);
    }

    public function test_esvaziar_o_email_no_app_nao_o_limpa_no_google(): void
    {
        $this->connect();
        $this->fakeGoogle(['get' => Http::response($this->rich(), 200)]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo', 'email' => null]);

        $this->assertSame('updated', $this->sync($contact));

        $this->assertNotContains('emailAddresses', $this->mask($this->sent(':updateContact', 'PATCH')[0]));
    }

    public function test_somar_devolve_as_entradas_do_google_intactas_com_tipo_e_estrutura(): void
    {
        $this->connect();
        $meta = ['metadata' => ['source' => ['type' => 'CONTACT']]];
        $google = array_merge($this->person('people/c1', 'E1'), [
            'addresses' => [['streetAddress' => 'Rua A, 1', 'city' => 'Ribeirão Preto', 'postalCode' => '14000-000', 'type' => 'home', 'formattedType' => 'Casa', 'formattedValue' => 'Rua A, 1, Ribeirão Preto'] + $meta],
            'emailAddresses' => [['value' => 'w@x.com', 'type' => 'work', 'formattedType' => 'Trabalho'] + $meta],
        ]);
        $this->fakeGoogle(['get' => Http::response($google, 200)]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo', 'email' => 'novo@x.com', 'address' => 'Rua Nova, 9']);

        $this->assertSame('updated', $this->sync($contact));

        $body = $this->patchBody();
        $this->assertSame([
            ['streetAddress' => 'Rua A, 1', 'city' => 'Ribeirão Preto', 'postalCode' => '14000-000', 'type' => 'home', 'formattedValue' => 'Rua A, 1, Ribeirão Preto'],
            ['formattedValue' => 'Rua Nova, 9'],
        ], $body['addresses']);
        $this->assertSame([['value' => 'w@x.com', 'type' => 'work'], ['value' => 'novo@x.com']], $body['emailAddresses']);
    }

    public function test_somar_nao_copia_e_mail_de_outra_fonte_para_o_contato(): void
    {
        $this->connect();
        $google = array_merge($this->person('people/c1', 'E1'), [
            'emailAddresses' => [['value' => 'p@profile.com', 'metadata' => ['source' => ['type' => 'PROFILE']]]],
        ]);
        $this->fakeGoogle(['get' => Http::response($google, 200)]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo', 'email' => 'a@x.com']);

        $this->assertSame('updated', $this->sync($contact));

        $this->assertSame([['value' => 'a@x.com']], $this->patchBody()['emailAddresses']);
    }

    public function test_somar_nao_copia_telefone_de_outra_fonte_para_o_contato(): void
    {
        $this->connect();
        $google = array_merge($this->person('people/c1', 'E1'), [
            'phoneNumbers' => [['value' => '+551130001111', 'canonicalForm' => '+551130001111', 'metadata' => ['source' => ['type' => 'PROFILE']]]],
        ]);
        $this->fakeGoogle(['get' => Http::response($google, 200)]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo']);

        $this->assertSame('updated', $this->sync($contact));

        $this->assertSame([['value' => self::PHONE]], $this->patchBody()['phoneNumbers']);
    }

    public function test_organizacao_do_google_e_preservada_e_so_os_subcampos_do_app_sobrepoem(): void
    {
        $this->connect();
        $google = array_merge($this->person('people/c1', 'E1'), [
            'organizations' => [['name' => 'Acme', 'title' => 'Gerente', 'formattedType' => 'x', 'metadata' => ['source' => ['type' => 'CONTACT']]]],
        ]);
        $this->fakeGoogle(['get' => Http::response($google, 200)]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo', 'company' => 'Acme X', 'job_title' => null]);

        $this->assertSame('updated', $this->sync($contact));

        $patch = $this->sent(':updateContact', 'PATCH')[0];
        $this->assertContains('organizations', $this->mask($patch));
        $this->assertSame([['name' => 'Acme X', 'title' => 'Gerente']], $patch->data()['organizations']);
    }

    public function test_e_mail_sem_metadado_de_fonte_sobrevive_a_soma(): void
    {
        $this->connect();
        $google = array_merge($this->person('people/c1', 'E1'), ['emailAddresses' => [['value' => 'u@x.com', 'type' => 'home']]]);
        $this->fakeGoogle(['get' => Http::response($google, 200)]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo', 'email' => 'novo@x.com']);

        $this->assertSame('updated', $this->sync($contact));

        $this->assertSame([['value' => 'u@x.com', 'type' => 'home'], ['value' => 'novo@x.com']], $this->patchBody()['emailAddresses']);
    }

    public function test_contato_so_com_email_acha_pelo_email_sem_diferenciar_maiuscula_e_nao_mexe_nos_telefones_do_google(): void
    {
        $this->connect();
        $google = $this->person('people/c1', 'E1', self::PHONE, 'MARIA@silva.com.br');
        $this->fakeGoogle(['search' => ['maria@silva.com.br' => [$google]], 'get' => Http::response($google, 200)]);
        $contact = $this->contact(['wa_id' => null, 'lid' => '1@lid', 'email' => ' Maria@Silva.com.br ']);

        $this->assertSame('updated', $this->sync($contact));

        $this->assertCount(0, $this->sent(':createContact'));
        $this->assertSame('people/c1', $contact->fresh()?->google_resource_name);
        $this->assertArrayNotHasKey('phoneNumbers', $this->patchBody());
        $this->assertSame(['', 'maria@silva.com.br'], array_map(function (Request $r): string {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return (string) $q['query'];
        }, $this->sent(':searchContacts')), 'sem telefone do WhatsApp, só o e-mail é buscado');
    }

    public function test_prefixo_nao_e_igualdade(): void
    {
        $this->connect();
        $this->fakeGoogle(['search' => [self::PHONE => [$this->person('people/c7', 'E7', '+55169975249501')]]]);

        $this->assertSame('created', $this->sync($this->contact()));
        $this->assertCount(0, $this->sent(':updateContact'));
    }

    public function test_numero_estrangeiro_busca_so_pelo_mais_e_pelos_oito_finais(): void
    {
        $this->connect();
        $this->fakeGoogle();
        $this->sync($this->contact(['wa_id' => '14155551234@c.us']));

        $queries = array_map(function (Request $r): string {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return (string) $q['query'];
        }, $this->sent(':searchContacts'));
        $this->assertSame(['', '+14155551234', '55551234'], $queries);
    }

    public function test_acha_o_telefone_salvo_sem_55_e_sem_o_nono_digito(): void
    {
        $this->connect();
        $this->fakeGoogle(['search' => ['16997524950' => [$this->person('people/c1', 'E1', '(16) 9752-4950')]]]);
        $contact = $this->contact();

        $this->assertSame('updated', $this->sync($contact));

        $this->assertCount(0, $this->sent(':createContact'));
        $this->assertSame('people/c1', $contact->fresh()?->google_resource_name);
    }

    public function test_telefone_de_outro_ddd_com_os_mesmos_oito_finais_nao_e_ligado(): void
    {
        $this->connect();
        $this->fakeGoogle(['search' => ['97524950' => [$this->person('people/c1', 'E1', '(11) 99752-4950')]]]);
        $contact = $this->contact();

        $this->assertSame('created', $this->sync($contact));

        $this->assertCount(1, $this->sent(':createContact'));
        $this->assertSame('people/c9', $contact->fresh()?->google_resource_name);
    }

    public function test_dois_envios_seguidos_aquecem_uma_vez_e_esperam_uma_vez(): void
    {
        $this->connect();
        $this->fakeGoogle(['search' => ['+5516991112222' => [$this->person('people/c1', 'E1', '+5516991112222')]]]);

        $this->assertSame('created', $this->sync($this->contact()));
        $this->assertSame('updated', $this->sync($this->contact(['wa_id' => '5516991112222@c.us'])));

        $warmups = array_filter($this->sent(':searchContacts'), function (Request $r): bool {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return $q['query'] === '';
        });
        $this->assertCount(1, $warmups);
        Sleep::assertSequence([Sleep::for(3)->seconds()]);
    }

    public function test_adota_o_contato_existente_atualizando_so_o_que_o_app_tem(): void
    {
        $this->connect();
        $this->fakeGoogle(['search' => [self::PHONE => [$this->person('people/c1', 'E1')]]]);
        $contact = $this->contact();

        $this->assertSame('updated', $this->sync($contact));

        $this->assertCount(0, $this->sent(':createContact'));
        $patch = $this->sent(':updateContact', 'PATCH')[0];
        parse_str((string) parse_url($patch->url(), PHP_URL_QUERY), $query);
        $this->assertSame('names,phoneNumbers', $query['updatePersonFields'], 'sem organizations, e-mail etc.: o app não tem, o Google mantém');
        $this->assertSame('people/c1', $contact->fresh()?->google_resource_name);
    }

    public function test_busca_sem_etag_rele_o_contato_antes_de_atualizar(): void
    {
        $this->connect();
        $semEtag = ['resourceName' => 'people/c5', 'phoneNumbers' => [['value' => self::PHONE, 'canonicalForm' => self::PHONE]]];
        $this->fakeGoogle([
            'search' => [self::PHONE => [$semEtag]],
            'get' => Http::response($this->person('people/c5', 'E5'), 200),
        ]);
        $contact = $this->contact();

        $this->assertSame('updated', $this->sync($contact));

        $patch = $this->sent(':updateContact', 'PATCH')[0];
        $this->assertSame('E5', $patch->data()['metadata']['sources'][0]['etag'], 'o etag vem da releitura, nunca vazio');
        $this->assertNull($contact->fresh()?->google_error);
    }

    public function test_busca_so_com_etag_do_topo_rele_e_manda_etag_e_id_da_fonte(): void
    {
        $this->connect();
        $soTopo = ['resourceName' => 'people/c5', 'etag' => 'etag-da-pessoa', 'phoneNumbers' => [['value' => self::PHONE, 'canonicalForm' => self::PHONE]]];
        $lido = $this->person('people/c5', 'E5');
        $lido['metadata']['sources'][0]['id'] = 'c5';
        $this->fakeGoogle(['search' => [self::PHONE => [$soTopo]], 'get' => Http::response($lido, 200)]);

        $this->assertSame('updated', $this->sync($this->contact()));

        $patch = $this->sent(':updateContact', 'PATCH')[0];
        $this->assertSame([['type' => 'CONTACT', 'id' => 'c5', 'etag' => 'E5']], $patch->data()['metadata']['sources']);
    }

    public function test_sem_etag_nem_depois_da_releitura_falha_sem_chamar_o_patch_e_explica_no_log(): void
    {
        Log::spy();
        $this->connect();
        $semEtag = [
            'resourceName' => 'people/c5',
            'metadata' => ['sources' => [['type' => 'PROFILE']]],
            'phoneNumbers' => [['value' => self::PHONE, 'canonicalForm' => self::PHONE]],
        ];
        $this->fakeGoogle(['search' => [self::PHONE => [$semEtag]], 'get' => Http::response($semEtag, 200)]);
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $this->assertCount(0, $this->sent(':updateContact'));
        $this->assertSame('invalid_response', $contact->fresh()?->google_error);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => str_contains((string) $context['detail'], 'people/c5')
            && str_contains((string) $context['detail'], 'PROFILE'));
    }

    public function test_contato_ja_espelhado_nunca_limpa_no_google_o_campo_esvaziado_no_app(): void
    {
        $this->connect();
        $this->fakeGoogle();
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'hash-antigo', 'company' => null]);

        $this->assertSame('updated', $this->sync($contact));

        $patch = $this->sent(':updateContact', 'PATCH')[0];
        parse_str((string) parse_url($patch->url(), PHP_URL_QUERY), $query);
        $this->assertSame('names,phoneNumbers', $query['updatePersonFields']);
        $this->assertSame('E2', $contact->fresh()?->google_etag);
    }

    public function test_mesmo_hash_e_resource_name_nao_faz_nenhuma_chamada(): void
    {
        $this->connect();
        $this->fakeGoogle();
        $contact = $this->contact(['google_resource_name' => 'people/c1']);
        $this->sync($contact);
        Http::fake();
        $again = $contact->fresh();

        $this->assertSame('unchanged', $this->sync($again));

        Http::assertNothingSent();
    }

    public function test_etag_velho_rele_e_tenta_uma_vez(): void
    {
        $this->connect();
        $conflict = Http::response(['error' => ['code' => 400, 'status' => 'FAILED_PRECONDITION']], 400);
        $this->fakeGoogle(['patch' => [$conflict, Http::response($this->person('people/c1', 'E3'), 200)]]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo']);

        $this->assertSame('updated', $this->sync($contact));

        $this->assertCount(2, $this->sent(':updateContact'));
        $this->assertCount(2, $this->sent('/people/c1', 'GET'));
        $this->assertSame('E3', $contact->fresh()?->google_etag);
    }

    public function test_conflito_que_persiste_vira_falha_conflict(): void
    {
        $this->connect();
        $conflict = Http::response(['error' => ['code' => 400, 'status' => 'FAILED_PRECONDITION']], 400);
        $this->fakeGoogle(['patch' => [$conflict, $conflict, $conflict]]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo']);

        $this->assertSame('failed', $this->sync($contact));

        $this->assertCount(2, $this->sent(':updateContact'), 'uma nova tentativa só');
        $this->assertSame('conflict', $contact->fresh()?->google_error);
    }

    public function test_conflito_com_o_contato_sumido_na_releitura_falha_sem_nova_tentativa(): void
    {
        $this->connect();
        $conflict = Http::response(['error' => ['code' => 400, 'status' => 'FAILED_PRECONDITION']], 400);
        $this->fakeGoogle([
            'patch' => [$conflict],
            'get' => [Http::response($this->person('people/c1', 'E1'), 200), Http::response('', 404)],
        ]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo']);

        $this->assertSame('failed', $this->sync($contact));

        $this->assertCount(1, $this->sent(':updateContact'), 'sem contato para reler, não há segunda tentativa');
        $this->assertSame('conflict', $contact->fresh()?->google_error);
    }

    public function test_contato_que_o_google_ja_tem_igual_nao_manda_patch_e_fica_em_dia(): void
    {
        $this->connect();
        $igual = $this->person('people/c1', 'E1', '', 'maria@silva.com.br');
        $igual['names'] = [['displayName' => 'Maria Silva', 'metadata' => ['source' => ['type' => 'CONTACT']]]];
        $this->fakeGoogle(['get' => Http::response($igual, 200)]);
        $contact = $this->contact(['wa_id' => '123@lid', 'email' => 'maria@silva.com.br', 'google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo']);

        $this->assertSame('updated', $this->sync($contact));

        $this->assertCount(0, $this->sent(':updateContact'));
        $fresh = $contact->fresh();
        $this->assertSame('E1', $fresh?->google_etag);
        $this->assertNull($fresh?->google_error);
        $this->assertNotNull($fresh?->google_synced_at);
    }

    public function test_etag_que_so_vem_na_segunda_leitura_e_usado_no_patch(): void
    {
        $this->connect();
        $semEtag = ['resourceName' => 'people/c5', 'metadata' => ['sources' => [['type' => 'PROFILE']]], 'phoneNumbers' => [['value' => self::PHONE, 'canonicalForm' => self::PHONE]]];
        $this->fakeGoogle([
            'search' => [self::PHONE => [$semEtag]],
            'get' => [Http::response($semEtag, 200), Http::response($this->person('people/c5', 'E5'), 200)],
        ]);

        $this->assertSame('updated', $this->sync($this->contact()));

        $patch = $this->sent(':updateContact', 'PATCH')[0];
        $this->assertSame('E5', $patch->data()['metadata']['sources'][0]['etag']);
        $this->assertCount(2, $this->sent('/people/c5', 'GET'));
    }

    public function test_token_que_nao_renova_falha_com_o_motivo_da_conta_e_nao_chama_o_google(): void
    {
        $this->connect();
        GoogleConnection::query()->update(['expires_at' => now()->subMinute()]);
        Http::fake(['oauth2.googleapis.com/*' => Http::response('boom', 503)]);
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $fresh = $contact->fresh();
        $this->assertSame('token_refresh_failed', $fresh?->google_error);
        $this->assertNotNull($fresh?->google_attempted_at);
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), 'people'));
    }

    public function test_contato_apagado_no_google_e_recriado(): void
    {
        $this->connect();
        $this->fakeGoogle(['get' => Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND']], 404)]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo']);

        $this->assertSame('created', $this->sync($contact));

        $this->assertSame('people/c9', $contact->fresh()?->google_resource_name);
    }

    /** Cada chamada ao Google "demora" 20 s no relógio de teste; o token novo não conta. */
    private function fakeSlowGoogle(callable $respond): void
    {
        Carbon::setTestNow(now());
        Http::fake(function (Request $request) use ($respond) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'novo', 'expires_in' => 3600], 200);
            }

            Carbon::setTestNow(now()->addSeconds(20));

            return $respond($request);
        });
    }

    public function test_o_envio_para_no_prazo_de_90_segundos_sem_criar_nada(): void
    {
        $this->connect();
        $this->fakeSlowGoogle(fn (Request $r) => Http::response([], 200));
        $contact = $this->contact(['email' => 'maria@silva.com.br']);

        $this->assertSame('failed', $this->sync($contact));

        $this->assertSame('unavailable', $contact->fresh()?->google_error);
        $this->assertCount(0, $this->sent(':createContact'));
        $this->assertCount(5, $this->sent(':searchContacts'));
    }

    public function test_o_prazo_e_um_so_mesmo_depois_de_renovar_o_token(): void
    {
        $this->connect();
        $this->fakeSlowGoogle(fn (Request $r) => str_contains($r->url(), ':createContact') ? Http::response(['error' => ['code' => 401]], 401) : Http::response([], 200));
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $this->assertSame('unavailable', $contact->fresh()?->google_error);
        $this->assertCount(1, $this->sent(':createContact'), 'o client novo não ganha prazo novo');
    }

    public function test_o_prazo_conta_desde_antes_do_refresh_do_token(): void
    {
        $this->connect();
        GoogleConnection::query()->update(['expires_at' => now()->subMinute()]);
        Carbon::setTestNow(now());
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                Carbon::setTestNow(now()->addSeconds(85));

                return Http::response(['access_token' => 'novo', 'expires_in' => 3600], 200);
            }

            return Http::response([], 200);
        });
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $this->assertSame('unavailable', $contact->fresh()?->google_error);
        $this->assertCount(0, $this->sent(':searchContacts'), 'o refresh de 85 s já gastou o prazo');
    }

    public function test_sem_tempo_para_renovar_o_token_nao_chama_o_refresh(): void
    {
        $this->connect();
        Carbon::setTestNow(now());
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), ':createContact')) {
                Carbon::setTestNow(now()->addSeconds(80));

                return Http::response(['error' => ['code' => 401]], 401);
            }

            return Http::response([], 200);
        });
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $this->assertSame('unavailable', $contact->fresh()?->google_error);
        $this->assertCount(0, $this->sent('oauth2.googleapis.com'), 'sobram 10 s e o refresh pode levar 15');
        $this->assertCount(1, $this->sent(':createContact'));
    }

    public function test_a_espera_do_aquecimento_tambem_respeita_o_prazo(): void
    {
        $this->connect();
        Carbon::setTestNow(now());
        Http::fake(function (Request $request) {
            Carbon::setTestNow(now()->addSeconds(88));

            return Http::response([], 200);
        });
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $this->assertSame('unavailable', $contact->fresh()?->google_error);
        $this->assertCount(1, $this->sent(':searchContacts'), 'só o aquecimento: a espera de 3 s não cabe');
        Sleep::assertNeverSlept();
    }

    public function test_401_renova_o_token_uma_vez_e_conclui_o_envio(): void
    {
        $this->connect();
        $unauthorized = Http::response(['error' => ['code' => 401]], 401);
        $created = $this->person('people/c9', 'E9');
        $calls = 0;
        Http::fake(function (Request $request) use ($unauthorized, $created, &$calls) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'novo', 'expires_in' => 3600], 200);
            }

            if (str_contains($request->url(), ':createContact')) {
                return ++$calls === 1 ? $unauthorized : Http::response($created, 200);
            }

            return Http::response([], 200);
        });
        $contact = $this->contact();

        $this->assertSame('created', $this->sync($contact));

        $this->assertSame(GoogleConnectionStatus::CONNECTED, GoogleConnection::query()->firstOrFail()->status);
        $this->assertSame('novo', GoogleConnection::query()->firstOrFail()->access_token);
    }

    public function test_401_com_falha_passageira_do_refresh_nao_pede_nova_autorizacao(): void
    {
        $this->connect();
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response([], 500);
            }

            return str_contains($request->url(), ':createContact') ? Http::response(['error' => ['code' => 401]], 401) : Http::response([], 200);
        });
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $fresh = $contact->fresh();
        $this->assertSame('unavailable', $fresh?->google_error);
        $this->assertNotNull($fresh?->google_attempted_at);
        $this->assertSame(GoogleConnectionStatus::CONNECTED, GoogleConnection::query()->firstOrFail()->status);
    }

    public function test_401_que_persiste_depois_de_renovar_pede_nova_autorizacao(): void
    {
        $this->connect();
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'novo', 'expires_in' => 3600], 200);
            }

            return str_contains($request->url(), ':createContact') ? Http::response(['error' => ['code' => 401]], 401) : Http::response([], 200);
        });
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $this->assertSame('unauthorized', $contact->fresh()?->google_error);
        $this->assertSame(GoogleConnectionStatus::NEEDS_REAUTH, GoogleConnection::query()->firstOrFail()->status);
    }

    public function test_401_com_a_autorizacao_revogada_pede_nova_autorizacao(): void
    {
        $this->connect();
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['error' => 'invalid_grant'], 400);
            }

            return str_contains($request->url(), ':createContact') ? Http::response(['error' => ['code' => 401]], 401) : Http::response([], 200);
        });

        $this->assertSame('failed', $this->sync($this->contact()));

        $this->assertSame(GoogleConnectionStatus::NEEDS_REAUTH, GoogleConnection::query()->firstOrFail()->status);
    }

    public function test_403_comum_de_um_contato_nao_desconecta_a_conta(): void
    {
        $this->connect();
        $this->fakeGoogle(['create' => Http::response(['error' => ['code' => 403, 'status' => 'PERMISSION_DENIED']], 403)]);
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $this->assertSame('forbidden', $contact->fresh()?->google_error);
        $this->assertNotNull($contact->fresh()?->google_attempted_at);
        $this->assertSame(GoogleConnectionStatus::CONNECTED, GoogleConnection::query()->firstOrFail()->status);
    }

    public function test_403_por_escopo_insuficiente_pede_nova_autorizacao(): void
    {
        $this->connect();
        $this->fakeGoogle(['create' => Http::response(['error' => ['code' => 403, 'status' => 'PERMISSION_DENIED', 'details' => [['reason' => 'ACCESS_TOKEN_SCOPE_INSUFFICIENT']]]], 403)]);
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $this->assertSame('insufficient_scope', $contact->fresh()?->google_error);
        $this->assertSame(GoogleConnectionStatus::NEEDS_REAUTH, GoogleConnection::query()->firstOrFail()->status);
    }

    public function test_api_desligada_nao_derruba_a_conexao(): void
    {
        $this->connect();
        $this->fakeGoogle(['create' => Http::response(['error' => ['code' => 403, 'details' => [['reason' => 'SERVICE_DISABLED']]]], 403)]);
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $this->assertSame('api_disabled', $contact->fresh()?->google_error);
        $this->assertSame(GoogleConnectionStatus::CONNECTED, GoogleConnection::query()->firstOrFail()->status);
    }

    public function test_429_persistente_vira_falha_rate_limited(): void
    {
        $this->connect();
        $this->fakeGoogle(['create' => Http::response('', 429)]);
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        $this->assertSame('rate_limited', $contact->fresh()?->google_error);
    }

    public function test_falha_do_google_vai_para_o_log_com_o_motivo_que_ele_devolveu(): void
    {
        Log::spy();
        $this->connect();
        $this->fakeGoogle(['create' => Http::response(['error' => [
            'code' => 400,
            'status' => 'INVALID_ARGUMENT',
            'message' => "Invalid value at 'person.birthdays[0]'",
            'details' => [['fieldViolations' => [['field' => 'person.birthdays[0].date', 'description' => 'invalid date']]]],
        ]], 400)]);
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['contact'] === $contact->id
            && $context['reason'] === 'bad_request'
            && $context['http'] === 400
            && str_contains((string) $context['detail'], 'person.birthdays[0].date (invalid date)'));
        $this->assertSame('bad_request', $contact->fresh()?->google_error);
    }

    public function test_falha_sem_resposta_do_google_loga_so_o_codigo(): void
    {
        Log::spy();
        $this->connect();
        $this->fakeGoogle(['create' => Http::response('', 500)]);
        $contact = $this->contact();

        $this->assertSame('failed', $this->sync($contact));

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['reason'] === 'unavailable'
            && $context['http'] === 500
            && $context['detail'] === null);
    }

    public function test_sucesso_limpa_o_erro_anterior(): void
    {
        $this->connect();
        $this->fakeGoogle();
        $contact = $this->contact(['google_error' => 'rate_limited']);

        $this->sync($contact);

        $this->assertNull($contact->fresh()?->google_error);
    }

    public function test_sem_token_utilizavel_falha_sem_chamar_o_google(): void
    {
        $this->connect(GoogleConnectionStatus::NEEDS_REAUTH);
        Http::fake();
        $contact = $this->contact();

        $this->assertSame('skipped', $this->sync($contact));

        Http::assertNothingSent();
    }

    /**
     * @param  list<array<string, string>>  $phones
     * @return array<string, mixed>
     */
    private function personWithPhones(array $phones): array
    {
        return ['phoneNumbers' => array_map(fn (array $p): array => $p + ['canonicalForm' => $p['value']], $phones)] + $this->person('people/c1', 'E1');
    }

    /** @return array<string, mixed> */
    private function patchBody(): array
    {
        $patch = $this->sent(':updateContact', 'PATCH');
        $this->assertCount(1, $patch);

        return $patch[0]->data();
    }

    public function test_adocao_soma_os_telefones_do_google_aos_do_app_sem_apagar_nenhum(): void
    {
        $this->connect();
        $google = $this->personWithPhones([['value' => '+551130001111', 'type' => 'work'], ['value' => self::PHONE]]);
        $this->fakeGoogle(['search' => [self::PHONE => [$google]], 'get' => Http::response($google, 200)]);

        $this->assertSame('updated', $this->sync($this->contact(['phone2' => '11 97777-6666'])));

        $this->assertSame(
            [['value' => '+551130001111', 'type' => 'work'], ['value' => self::PHONE], ['value' => '11 97777-6666']],
            $this->patchBody()['phoneNumbers'],
        );
        $this->assertSame('Maria Silva', $this->patchBody()['names'][0]['unstructuredName']);
    }

    public function test_telefone_do_app_que_o_google_ja_tem_nao_duplica_com_ou_sem_55_e_nono_digito(): void
    {
        $this->connect();
        $google = $this->personWithPhones([['value' => '+551177776666'], ['value' => self::PHONE]]);
        $this->fakeGoogle(['search' => [self::PHONE => [$google]], 'get' => Http::response($google, 200)]);

        $this->assertSame('updated', $this->sync($this->contact(['phone2' => '(11) 97777-6666'])));

        $this->assertSame([['value' => '+551177776666'], ['value' => self::PHONE]], $this->patchBody()['phoneNumbers']);
    }

    public function test_contato_ja_espelhado_editado_no_app_tambem_soma_os_telefones(): void
    {
        $this->connect();
        $google = $this->personWithPhones([['value' => '+551130001111', 'type' => 'home']]);
        $this->fakeGoogle(['get' => Http::response($google, 200)]);
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo', 'name' => 'Maria Souza']);

        $this->assertSame('updated', $this->sync($contact));

        $body = $this->patchBody();
        $this->assertSame([['value' => '+551130001111', 'type' => 'home'], ['value' => self::PHONE]], $body['phoneNumbers']);
        $this->assertSame('Maria Souza', $body['names'][0]['unstructuredName']);
    }

    public function test_telefone_estrangeiro_e_fixo_de_dez_digitos_do_google_ficam_junto_com_o_do_app(): void
    {
        $this->connect();
        $google = $this->personWithPhones([['value' => '+1 415 555 1234'], ['value' => '(16) 3322-1100'], ['value' => self::PHONE]]);
        $this->fakeGoogle(['search' => [self::PHONE => [$google]], 'get' => Http::response($google, 200)]);

        $this->assertSame('updated', $this->sync($this->contact()));

        $this->assertSame([['value' => '+1 415 555 1234'], ['value' => '(16) 3322-1100'], ['value' => self::PHONE]], $this->patchBody()['phoneNumbers']);
    }

    public function test_telefone_curto_demais_para_ter_ddi_conta_pelos_digitos_digitados_e_nao_duplica(): void
    {
        $this->connect();
        $google = $this->personWithPhones([['value' => '12345'], ['value' => self::PHONE]]);
        $this->fakeGoogle(['search' => [self::PHONE => [$google]], 'get' => Http::response($google, 200)]);

        $this->assertSame('updated', $this->sync($this->contact(['phone2' => '12345'])));

        $this->assertSame([['value' => '12345'], ['value' => self::PHONE]], $this->patchBody()['phoneNumbers']);
    }

    public function test_retry_de_conflito_leva_os_telefones_da_leitura_nova(): void
    {
        $this->connect();
        $gets = [
            Http::response($this->personWithPhones([['value' => '+551130001111']]), 200),
            Http::response($this->personWithPhones([['value' => '+551140002222']]), 200),
        ];
        $patches = [
            Http::response(['error' => ['code' => 400, 'status' => 'FAILED_PRECONDITION']], 400),
            Http::response($this->person('people/c1', 'E3'), 200),
        ];
        Http::fake(function (Request $request) use (&$gets, &$patches) {
            return str_contains($request->url(), ':updateContact') ? array_shift($patches) : array_shift($gets);
        });
        $contact = $this->contact(['google_resource_name' => 'people/c1', 'google_payload_hash' => 'antigo']);

        $this->assertSame('updated', $this->sync($contact));

        $patch = $this->sent(':updateContact', 'PATCH');
        $this->assertCount(2, $patch);
        $this->assertSame([['value' => '+551140002222'], ['value' => self::PHONE]], $patch[1]->data()['phoneNumbers']);
    }
}
