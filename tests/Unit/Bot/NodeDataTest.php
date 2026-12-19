<?php

namespace Tests\Unit\Bot;

use App\Services\Bot\Flow\NodeData;
use PHPUnit\Framework\TestCase;

use function restore_error_handler;
use function set_error_handler;
use function var_export;

class NodeDataTest extends TestCase
{
    public function test_bool_so_aceita_true_um_e_texto_um(): void
    {
        foreach ([true, 1, '1'] as $value) {
            $this->assertTrue((new NodeData(['k' => $value]))->bool('k'), var_export($value, true));
        }

        foreach ([false, 0, 2, '0', 'true', null] as $value) {
            $this->assertFalse((new NodeData(['k' => $value]))->bool('k'), var_export($value, true));
        }

        $this->assertFalse((new NodeData)->bool('k'));
    }

    public function test_string_converte_numero_e_usa_o_padrao_no_resto(): void
    {
        $this->assertSame('5', (new NodeData(['k' => 5]))->string('k'));
        $this->assertSame('1.5', (new NodeData(['k' => 1.5]))->string('k'));
        $this->assertSame('x', (new NodeData(['k' => ['a']]))->string('k', 'x'));
    }

    public function test_int_usa_o_padrao_sem_numero_e_trunca_o_que_e_numero(): void
    {
        $this->assertSame(0, (new NodeData)->int('k'));
        $this->assertSame(7, (new NodeData(['k' => 'x']))->int('k', 7));
        $this->assertSame(2, (new NodeData(['k' => '2.9']))->int('k'));
        $this->assertIsInt((new NodeData(['k' => 1.0E+25]))->int('k'));
    }

    /** Número fora do intervalo do int: o cast daria aviso no PHP 8.5 (o Laravel o transforma em exceção); vale o padrão. */
    public function test_int_fora_do_intervalo_volta_ao_padrao_sem_aviso(): void
    {
        $this->assertSame(3, (new NodeData(['k' => '1e30']))->int('k', 3));
        $this->assertSame(3, (new NodeData(['k' => -1.0E+25]))->int('k', 3));
        $this->assertSame(PHP_INT_MAX >> 1, (new NodeData(['k' => (string) (PHP_INT_MAX >> 1)]))->int('k'));
        $this->assertSame(PHP_INT_MAX, (new NodeData(['k' => (string) PHP_INT_MAX]))->int('k'));
        $this->assertSame(3, (new NodeData(['k' => '9223372036854775808']))->int('k', 3)); // um acima do máximo

    }

    /** Sem o cast o retorno int receberia 2.9, e o PHP avisa da perda de precisão (a mutação reprova aviso). */
    public function test_int_de_fracao_devolve_int_sem_depreciacao(): void
    {
        $avisos = [];
        set_error_handler(function (int $level, string $message) use (&$avisos): bool {
            $avisos[] = $message;

            return true;
        });

        try {
            $int = (new NodeData(['k' => 2.9]))->int('k');
        } finally {
            restore_error_handler();
        }

        $this->assertSame(2, $int);
        $this->assertSame([], $avisos);
    }

    public function test_strings_converte_numero_e_esvazia_o_que_nao_e_texto(): void
    {
        $this->assertSame(['a', '5', ''], (new NodeData(['k' => ['x' => 'a', 'y' => 5, 'z' => ['b']]]))->strings('k'));
    }

    public function test_list_devolve_lista_reindexada(): void
    {
        $this->assertSame([1, 2], (new NodeData(['k' => ['a' => 1, 'b' => 2]]))->list('k'));
        $this->assertSame([], (new NodeData(['k' => 'texto']))->list('k'));
    }
}
