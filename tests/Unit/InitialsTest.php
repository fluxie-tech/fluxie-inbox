<?php

namespace Tests\Unit;

use App\Support\Initials;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InitialsTest extends TestCase
{
    /** A mesma regra do `flux:avatar`, para o cabeçalho e o cartão da Fila mostrarem as mesmas iniciais. */
    #[DataProvider('nomes')]
    public function test_iniciais_seguem_a_regra_do_flux(string $nome, string $esperado): void
    {
        $this->assertSame($esperado, Initials::of($nome));
    }

    /** @return array<string, array{string, string}> */
    public static function nomes(): array
    {
        return [
            'duas partes' => ['Maria Souza', 'MS'],
            'espaços sobrando' => ['  Ana   Paula  Lima ', 'AP'],
            'uma parte' => ['maria', 'Ma'],
            'acento maiúsculo' => ['Édson Lima', 'ÉL'],
            'acento minúsculo fica como está (strtoupper só mexe em ASCII)' => ['ágatha', 'ág'],
            'vazio' => ['', ''],
            'só espaços' => ['   ', ''],
            'nome em minúsculas' => ['maria souza', 'MS'],
            'segunda parte com acento' => ['Ana Édson', 'AÉ'],
            'uma parte em maiúsculas' => ['MARIA', 'Ma'],
            'tab antes do nome' => ["\tmaria", 'Ma'],
            'quebra de linha no fim' => ["Ana\n", 'An'],
            'telefone' => ['+55 16 99752-4950', '+1'],
        ];
    }
}
