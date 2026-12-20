<?php

namespace Tests\Unit;

use App\Services\Inbox\SpecialContent;
use PHPUnit\Framework\TestCase;

class SpecialContentContactsTest extends TestCase
{
    public function test_le_nome_iniciais_e_telefones_de_cada_linha(): void
    {
        $contacts = SpecialContent::contacts("Contato: Maria Souza (+55 16 99999-0001)\nContato: Beto (+55 11 90000-0002, +55 11 3000-0000)");

        $this->assertSame([
            ['name' => 'Maria Souza', 'initials' => 'MS', 'phones' => ['+55 16 99999-0001']],
            ['name' => 'Beto', 'initials' => 'B', 'phones' => ['+55 11 90000-0002', '+55 11 3000-0000']],
        ], $contacts);
    }

    public function test_parenteses_no_nome_nao_viram_telefone(): void
    {
        $this->assertSame(
            [['name' => 'Maria (Vendas)', 'initials' => 'MV', 'phones' => ['+55 16 99999-0001']]],
            SpecialContent::contacts('Contato: Maria (Vendas) (+55 16 99999-0001)'),
        );
        $this->assertSame(
            [['name' => 'Maria (Vendas)', 'initials' => 'MV', 'phones' => []]],
            SpecialContent::contacts('Contato: Maria (Vendas)'),
        );
    }

    public function test_linha_que_nao_e_de_contato_e_ignorada(): void
    {
        $this->assertSame([], SpecialContent::contacts("texto qualquer\n"));
    }

    public function test_linha_que_nao_e_de_contato_nao_interrompe_a_leitura(): void
    {
        $this->assertSame(
            [['name' => 'Ana', 'initials' => 'A', 'phones' => []]],
            SpecialContent::contacts("texto qualquer\nContato: Ana"),
        );
    }

    public function test_espacos_nas_bordas_da_linha_e_do_nome_saem(): void
    {
        $this->assertSame(
            [['name' => 'Maria', 'initials' => 'M', 'phones' => ['+55 11 90000-0001']]],
            SpecialContent::contacts('  Contato:  Maria  (+55 11 90000-0001)  '),
        );
    }

    public function test_so_o_que_tem_digito_e_telefone_e_a_lista_recomeca_do_zero(): void
    {
        $this->assertSame(
            [['name' => 'Ana', 'initials' => 'A', 'phones' => ['+55 11 90000-0001']]],
            SpecialContent::contacts('Contato: Ana (Vendas, +55 11 90000-0001)'),
        );
    }

    public function test_parenteses_vazios_nao_entram_no_nome(): void
    {
        $this->assertSame([['name' => 'Maria', 'initials' => 'M', 'phones' => []]], SpecialContent::contacts('Contato: Maria ()'));
    }

    public function test_linha_com_texto_que_nao_e_utf8_e_ignorada(): void
    {
        $this->assertSame([], SpecialContent::contacts("Contato: Jo\xE3o (+55 11 90000-0001)"));
    }

    public function test_iniciais_sao_as_das_duas_primeiras_palavras_em_maiuscula_acentuada(): void
    {
        $this->assertSame('AM', SpecialContent::contacts('Contato: Ana Maria Souza')[0]['initials']);
        $this->assertSame('ÉÂ', SpecialContent::contacts('Contato: élio ângelo')[0]['initials']);
    }
}
