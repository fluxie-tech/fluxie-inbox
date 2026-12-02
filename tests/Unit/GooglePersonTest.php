<?php

namespace Tests\Unit;

use App\Services\Google\GooglePerson;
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
}
