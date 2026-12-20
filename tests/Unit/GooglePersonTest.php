<?php

namespace Tests\Unit;

use App\Services\Google\GooglePeopleException;
use App\Services\Google\GooglePerson;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GooglePersonTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function api(array $fields = []): array
    {
        return ['resourceName' => 'people/c1', 'metadata' => ['sources' => [['type' => 'CONTACT', 'id' => 'c1', 'etag' => 'E1']]]] + $fields;
    }

    private function contactMeta(bool $primary = false): array
    {
        return ['source' => ['type' => 'CONTACT', 'id' => 'c1']] + ($primary ? ['primary' => true] : []);
    }

    public function test_nome_principal_vence_o_secundario(): void
    {
        $person = GooglePerson::fromApi($this->api(['names' => [
            ['displayName' => 'Secundário', 'metadata' => $this->contactMeta()],
            ['displayName' => 'Principal', 'metadata' => $this->contactMeta(true)],
        ]]));

        $this->assertSame('Principal', $person->name);
    }

    public function test_nome_so_da_fonte_profile_nao_conta(): void
    {
        $person = GooglePerson::fromApi($this->api(['names' => [
            ['displayName' => 'Perfil', 'metadata' => ['source' => ['type' => 'PROFILE', 'id' => '1'], 'primary' => true]],
        ]]));

        $this->assertNull($person->name);
    }

    public function test_aniversario_sem_ano_e_nulo_e_com_os_tres_vale(): void
    {
        $semAno = GooglePerson::fromApi($this->api(['birthdays' => [['date' => ['month' => 5, 'day' => 3], 'metadata' => $this->contactMeta()]]]));
        $completo = GooglePerson::fromApi($this->api(['birthdays' => [['date' => ['year' => 1990, 'month' => 5, 'day' => 3], 'metadata' => $this->contactMeta()]]]));

        $this->assertNull($semAno->birthday);
        $this->assertSame(['year' => 1990, 'month' => 5, 'day' => 3], $completo->birthday);
    }

    public function test_organizacao_traz_empresa_e_cargo(): void
    {
        $person = GooglePerson::fromApi($this->api(['organizations' => [['name' => 'Dimetal', 'title' => 'Gerente', 'metadata' => $this->contactMeta()]]]));

        $this->assertSame('Dimetal', $person->company);
        $this->assertSame('Gerente', $person->jobTitle);
    }

    public function test_endereco_email_observacao_e_sites_da_fonte_contact(): void
    {
        $person = GooglePerson::fromApi($this->api([
            'addresses' => [['formattedValue' => 'Rua A, 1', 'metadata' => $this->contactMeta(true)], ['formattedValue' => 'Rua B, 2', 'metadata' => $this->contactMeta()]],
            'emailAddresses' => [['value' => 'a@b.com', 'metadata' => $this->contactMeta()]],
            'biographies' => [['value' => 'Cliente antigo', 'metadata' => $this->contactMeta()]],
            'urls' => [['value' => 'https://x.com', 'metadata' => $this->contactMeta()]],
        ]));

        $this->assertSame('Rua A, 1', $person->address);
        $this->assertSame(['Rua A, 1', 'Rua B, 2'], $person->addresses);
        $this->assertSame('a@b.com', $person->email);
        $this->assertSame('Cliente antigo', $person->notes);
        $this->assertSame(['https://x.com'], $person->urls);
    }

    public function test_primeira_chave_ou_item_sem_texto_passa_para_a_proxima(): void
    {
        $person = GooglePerson::fromApi($this->api([
            'names' => [
                ['metadata' => $this->contactMeta(true)],
                ['displayName' => '', 'unstructuredName' => 'Ana', 'metadata' => $this->contactMeta()],
            ],
            'emailAddresses' => [['value' => 5], ['value' => '', 'metadata' => $this->contactMeta()], ['value' => 'a@x.com']],
        ]));

        $this->assertSame('Ana', $person->name);
        $this->assertSame('a@x.com', $person->email);
        $this->assertSame('Bia', GooglePerson::fromApi($this->api(['names' => [['displayName' => 5, 'unstructuredName' => 'Bia']]]))->name);
    }

    public function test_lista_de_sites_so_leva_texto_nao_vazio(): void
    {
        $person = GooglePerson::fromApi($this->api(['urls' => [['value' => ''], ['value' => 5], ['type' => 'home'], 'lixo', ['value' => 'https://a.com'], ['value' => 'https://b.com']]]));

        $this->assertSame(['https://a.com', 'https://b.com'], $person->urls);
    }

    public function test_aniversario_ignora_item_sem_data_e_usa_o_seguinte(): void
    {
        $person = GooglePerson::fromApi($this->api(['birthdays' => [
            ['text' => 'sem data'],
            ['date' => 'x'],
            ['date' => ['year' => 1990, 'month' => 5, 'day' => 3]],
        ]]));

        $this->assertSame(['year' => 1990, 'month' => 5, 'day' => 3], $person->birthday);
    }

    public function test_entradas_levam_so_os_campos_gravaveis_com_valor(): void
    {
        $person = GooglePerson::fromApi($this->api([
            'organizations' => [
                ['name' => 'Acme', 'title' => '', 'department' => null, 'type' => 'work', 'startDate' => [], 'formattedType' => 'Trabalho', 'metadata' => $this->contactMeta()],
                ['title' => '', 'metadata' => $this->contactMeta()],
            ],
            'emailAddresses' => [['value' => 'a@x.com', 'type' => '', 'displayName' => null, 'formattedType' => 'Casa']],
        ]));

        $this->assertSame([['name' => 'Acme', 'type' => 'work']], $person->organizationEntries);
        $this->assertSame([['value' => 'a@x.com']], $person->emailEntries);
    }

    /** @return array<string, array{mixed}> */
    public static function respostasInuteis(): array
    {
        return ['texto' => ['people/c1'], 'nulo' => [null], 'sem nome' => [['etag' => 'x']], 'nome vazio' => [['resourceName' => '']], 'nome que não é texto' => [['resourceName' => 5]]];
    }

    #[DataProvider('respostasInuteis')]
    public function test_resposta_sem_resource_name_e_invalida(mixed $data): void
    {
        $this->expectException(GooglePeopleException::class);

        GooglePerson::fromApi($data);
    }

    public function test_telefones_usam_a_forma_canonica_e_e_mails_nunca(): void
    {
        $person = GooglePerson::fromApi($this->api([
            'phoneNumbers' => [
                ['value' => '(16) 99752-4950', 'canonicalForm' => '+5516997524950', 'type' => 'mobile'],
                ['value' => '16 3333-4444'],
                ['value' => ''],
                ['value' => null],
                ['type' => 'work'],
                ['canonicalForm' => '+551633334444'],
                'lixo',
            ],
            'emailAddresses' => [['value' => 'a@x.com', 'canonicalForm' => 'z@x.com'], 'lixo'],
        ]));

        $this->assertSame(['+5516997524950', '16 3333-4444', '+551633334444'], $person->phones);
        $this->assertSame(['a@x.com'], $person->emails);
        $this->assertSame([
            ['value' => '(16) 99752-4950', 'type' => 'mobile'],
            ['value' => '16 3333-4444'],
            ['value' => '+551633334444'],
        ], $person->phoneEntries);
    }

    public function test_fontes_informadas_so_as_com_tipo_texto_e_todas_elas(): void
    {
        $person = GooglePerson::fromApi(['resourceName' => 'people/c1', 'metadata' => ['sources' => [
            ['type' => 'CONTACT', 'id' => 'c1', 'etag' => 'E1'], ['id' => 'x'], 'lixo', ['type' => 5], ['type' => 'PROFILE'],
        ]]]);

        $this->assertSame(['CONTACT', 'PROFILE'], $person->sources);
        $this->assertSame(['E1', 'c1'], [$person->etag, $person->sourceId]);
    }
}
