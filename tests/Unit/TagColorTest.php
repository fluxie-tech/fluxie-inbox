<?php

namespace Tests\Unit;

use App\Enums\TagColor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TagColorTest extends TestCase
{
    public function test_o_verde_antigo_vira_o_tom_mais_proximo(): void
    {
        $this->assertInstanceOf(TagColor::class, TagColor::nearest('#2F855A'));
    }

    public function test_cada_tom_e_o_mais_proximo_do_proprio_swatch(): void
    {
        foreach (TagColor::cases() as $tone) {
            $this->assertSame($tone, TagColor::nearest($tone->swatch()), $tone->value);
        }
    }

    public function test_so_o_nome_do_tom_vale_nao_a_cor_livre(): void
    {
        $this->assertSame(TagColor::AZUL, TagColor::tryFrom('azul'));
        $this->assertNull(TagColor::tryFrom('#2F855A'));
    }

    public function test_o_padrao_existe_e_todo_tom_tem_rotulo(): void
    {
        $this->assertSame(TagColor::ARDOSIA, TagColor::default());

        foreach (TagColor::cases() as $tone) {
            $this->assertNotSame('', $tone->label());
        }
    }

    public function test_hex_invalido_cai_no_padrao(): void
    {
        $this->assertSame(TagColor::default(), TagColor::nearest('azul'));
    }

    /** @return array<string, array{string}> */
    public static function hexMalFormado(): array
    {
        return [
            'texto antes do hex' => ['x#ff0000'],
            'texto depois do hex' => ['#ff0000x'],
            'sete dígitos' => ['#ff00000'],
        ];
    }

    #[DataProvider('hexMalFormado')]
    public function test_hex_que_nao_e_so_o_hex_cai_no_padrao(string $hex): void
    {
        $this->assertSame(TagColor::default(), TagColor::nearest($hex));
    }

    /** @return array<string, array{string, TagColor}> */
    public static function corAntiga(): array
    {
        return [
            'vermelho' => ['#ff0000', TagColor::ROSA],
            'verde' => ['#00ff00', TagColor::TURQUESA],
            'azul' => ['#0000ff', TagColor::CEU],
            'preto' => ['#000000', TagColor::OLIVA],
            'branco em maiúsculas' => ['#FFFFFF', TagColor::LILAS],
            'cinza azulado' => ['#a0b0c0', TagColor::VIOLETA],
            'rosado' => ['#fedcba', TagColor::FUCSIA],
            'verde escuro' => ['#102030', TagColor::TURQUESA],
            'azul claro' => ['#40a0f0', TagColor::CEU],
            'cada canal conta' => ['#0a8c3f', TagColor::TURQUESA],
            'canal vermelho alto' => ['#f08c3f', TagColor::ROSA],
            'canal azul alto' => ['#0a8cff', TagColor::CEU],
        ];
    }

    #[DataProvider('corAntiga')]
    public function test_cor_antiga_vira_o_tom_mais_proximo_pela_distancia_nos_tres_canais(string $hex, TagColor $esperado): void
    {
        $this->assertSame($esperado, TagColor::nearest($hex));
    }

    public function test_empate_de_distancia_fica_com_o_primeiro_tom(): void
    {
        // Ponto médio exato entre AZUL (#6395d1) e CEU (#4d9bc3): mesma distância para os dois.
        $this->assertSame(TagColor::AZUL, TagColor::nearest('#5898ca'));
    }
}
