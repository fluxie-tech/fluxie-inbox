<?php

namespace Tests\Unit;

use App\Services\Google\GoogleAgenda;
use App\Services\Google\GoogleLists;
use App\Services\Google\GoogleOrganization;
use App\Services\Google\GooglePerson;
use App\Services\Google\GooglePhones;
use PHPUnit\Framework\TestCase;

use function array_keys;

/** O que vai ao Google soma ao que a pessoa já guardou lá: listas, organização e telefones. */
class GoogleMesclaTest extends TestCase
{
    /**
     * @param  list<array<string, mixed>>  $phones
     * @param  array<string, list<array<string, mixed>>>  $entries
     */
    private function google(array $phones = [], array $entries = []): GooglePerson
    {
        return new GooglePerson('people/c1', 'E1', [], [], [], '', $phones, new GoogleAgenda(entries: $entries));
    }

    public function test_listas_somam_ao_google_sem_repetir_e_so_e_mail_ignora_a_caixa(): void
    {
        $google = $this->google(entries: [
            'emailAddresses' => [['value' => ' A@X.com ', 'type' => 'home'], ['type' => 'work']],
            'addresses' => [['formattedValue' => ' Rua A, 1 ']],
            'urls' => [['value' => 'https://a.com']],
        ]);
        $person = [
            'emailAddresses' => [['value' => 'a@x.com'], ['value' => '  novo@x.com '], ['value' => 'NOVO@x.com'], 'lixo', ['value' => 5], ['value' => '   ']],
            'addresses' => [['formattedValue' => 'Rua A, 1'], ['formattedValue' => 'rua a, 1']],
            'urls' => [['value' => 'https://a.com'], ['value' => '   ']],
        ];

        $merged = GoogleLists::merge($person, ['emailAddresses', 'addresses', 'urls'], $google);

        $this->assertSame([['value' => ' A@X.com ', 'type' => 'home'], ['type' => 'work'], ['value' => 'novo@x.com']], $merged['emailAddresses']);
        $this->assertSame([['formattedValue' => ' Rua A, 1 '], ['formattedValue' => 'rua a, 1']], $merged['addresses']);
        $this->assertSame([['value' => 'https://a.com']], $merged['urls']);
    }

    public function test_listas_so_mexem_nos_campos_da_mascara_e_aceitam_campo_ausente_ou_torto(): void
    {
        $google = $this->google(entries: ['emailAddresses' => [['value' => 'g@x.com']], 'urls' => [['value' => 'https://g.com']]]);
        $person = ['emailAddresses' => [['value' => 'a@x.com']], 'urls' => 'torto', 'addresses' => [['formattedValue' => 'Rua A']]];

        $merged = GoogleLists::merge($person, ['emailAddresses', 'urls'], $google);

        $this->assertSame([['value' => 'g@x.com'], ['value' => 'a@x.com']], $merged['emailAddresses']);
        $this->assertSame([['value' => 'https://g.com']], $merged['urls']);
        $this->assertSame([['formattedValue' => 'Rua A']], $merged['addresses'], 'fora da máscara');
    }

    public function test_organizacao_so_sobrepoe_empresa_e_cargo_que_o_app_tem(): void
    {
        $google = $this->google(entries: ['organizations' => [['name' => 'G', 'title' => 'GT', 'department' => 'D'], ['name' => 'G2']]]);
        $person = ['names' => [['unstructuredName' => 'Ana']], 'organizations' => [['name' => 'N', 'title' => '', 'department' => 'X']]];

        $merged = GoogleOrganization::merge($person, ['organizations'], $google);

        $this->assertSame([['name' => 'N', 'title' => 'GT', 'department' => 'D'], ['name' => 'G2']], $merged['organizations']);
        $this->assertSame($person['names'], $merged['names']);
        $this->assertSame([['name' => 'G', 'title' => 'T', 'department' => 'D'], ['name' => 'G2']], GoogleOrganization::merge(['organizations' => [['title' => 'T']]], ['organizations'], $google)['organizations']);
        $this->assertSame([['name' => 'N']], GoogleOrganization::merge(['organizations' => [['name' => 'N']]], ['organizations'], $this->google())['organizations']);
    }

    public function test_organizacao_sem_nada_do_app_ou_fora_da_mascara_nao_muda_o_envio(): void
    {
        $google = $this->google(entries: ['organizations' => [['name' => 'G']]]);
        $fora = ['organizations' => [['name' => 'N']]];
        $vazia = ['organizations' => [['name' => '', 'title' => 5, 'department' => 'X']]];

        $this->assertSame($fora, GoogleOrganization::merge($fora, ['names'], $google));
        $this->assertSame($vazia, GoogleOrganization::merge($vazia, ['organizations'], $google));
        $this->assertSame([], GoogleOrganization::merge([], ['organizations'], $google));
    }

    public function test_telefones_somam_aos_do_google_sem_repetir_o_mesmo_numero(): void
    {
        $google = $this->google([['value' => '+5516997524950', 'type' => 'mobile']]);
        $person = ['names' => [['unstructuredName' => 'Ana']], 'phoneNumbers' => [
            ['value' => '+5516997524950'],
            ['value' => '16 99752-4950'],
            ['value' => '16 3333-4444'],
            ['value' => '16 98888-7777'],
            ['value' => '(16) 3333-4444'],
        ]];

        $merged = GooglePhones::merge($person, $google);

        $this->assertSame([['value' => '+5516997524950', 'type' => 'mobile'], ['value' => '16 3333-4444'], ['value' => '16 98888-7777']], $merged['phoneNumbers']);
        $this->assertSame($person['names'], $merged['names']);
        $this->assertSame(['phoneNumbers', 'names'], array_keys($merged));
    }

    public function test_telefone_sem_texto_ou_curto_demais_so_casa_com_ele_mesmo(): void
    {
        $google = $this->google([['value' => '123']]);

        $merged = GooglePhones::merge(['phoneNumbers' => [['value' => 123], ['value' => '123'], ['type' => 'x']]], $google);

        $this->assertSame([['value' => '123'], ['value' => 123]], $merged['phoneNumbers']);
    }

    public function test_sem_telefone_nenhum_a_chave_sai_do_envio(): void
    {
        $this->assertSame(['names' => [['unstructuredName' => 'Ana']]], GooglePhones::merge(['names' => [['unstructuredName' => 'Ana']], 'phoneNumbers' => []], $this->google()));
        $this->assertSame([], GooglePhones::merge([], $this->google()));
        $this->assertSame([], GooglePhones::merge(['phoneNumbers' => 'torto'], $this->google()));
    }
}
