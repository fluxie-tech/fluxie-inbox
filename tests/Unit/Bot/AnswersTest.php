<?php

namespace Tests\Unit\Bot;

use App\Services\Bot\Answers\Answers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AnswersTest extends TestCase
{
    /** @return array<string, array{string, string, string|null}> */
    public static function cases(): array
    {
        return [
            'cnpj com máscara' => ['cnpj', '11.222.333/0001-81', '11.222.333/0001-81'],
            'cnpj só números' => ['cnpj', '11222333000181', '11.222.333/0001-81'],
            'cnpj alfanumérico em minúsculas' => ['cnpj', '12abc34501de35', '12.ABC.345/01DE-35'],
            'cnpj com letra no dígito verificador' => ['cnpj', '12abc34501deAB', null],
            'cnpj dígito errado' => ['cnpj', '11222333000180', null],
            'cnpj só zeros' => ['cnpj', '00000000000000', null],
            'cnpj 13 posições' => ['cnpj', '1122233300018', null],
            'cnpj 15 posições' => ['cnpj', '112223330001811', null],
            'cpf válido' => ['cpf', '11122233396', '111.222.333-96'],
            'cpf com máscara' => ['cpf', '111.222.333-96', '111.222.333-96'],
            'cpf repetido' => ['cpf', '11111111111', null],
            'cpf dígito errado' => ['cpf', '11122233395', null],
            'cep sem hífen' => ['cep', '01310100', '01310-100'],
            'cep com hífen' => ['cep', '01310-100', '01310-100'],
            'cep curto' => ['cep', '1310100', null],
            'cep com ponto' => ['cep', '01.310-100', '01310-100'],
            'cep não junta números separados' => ['cep', '123 45678', null],
            'cep no meio da frase' => ['cep', 'cep 01310 100 apto 12', '01310-100'],
            'cep com pontos' => ['cep', '01.310.100', '01310-100'],
            'cep com hífen entre espaços' => ['cep', '01310 - 100', '01310-100'],
            'telefone celular' => ['telefone', '11988887777', '(11) 98888-7777'],
            'telefone com +55 e máscara' => ['telefone', '+55 (11) 98888-7777', '(11) 98888-7777'],
            'telefone colado' => ['telefone', '(11)98888-7777', '(11) 98888-7777'],
            'telefone fixo' => ['telefone', '1133334444', '(11) 3333-4444'],
            'telefone sem ddd' => ['telefone', '988887777', null],
            'telefone com o 9 separado' => ['telefone', '(11) 9 8888-7777', '(11) 98888-7777'],
            'telefone com +55 e tudo separado' => ['telefone', '+55 11 9 8888 7777', '(11) 98888-7777'],
            'telefone com outro número na frase' => ['telefone', 'tenho 2 filhos, 16 99999-8888', '(16) 99999-8888'],
            'telefone não junta números separados' => ['telefone', 'apto 12 cep 01310100', null],
            'telefone com ddd 55' => ['telefone', '55 99999-8888', '(55) 99999-8888'],
            'telefone com dois espaços' => ['telefone', '(16)  99999-8888', '(16) 99999-8888'],
            'telefone com hífen entre espaços' => ['telefone', '16 - 99999 - 8888', '(16) 99999-8888'],
            'telefone com barra' => ['telefone', '16/99999-8888', '(16) 99999-8888'],
            'data válida' => ['data', '05/11/2026', '05/11/2026'],
            'data sem zero' => ['data', '5/11/2026', '05/11/2026'],
            'data impossível' => ['data', '31/02/2026', null],
            'bissexto inexistente' => ['data', '29/02/2025', null],
            'bissexto existente' => ['data', '29/02/2024', '29/02/2024'],
            'data iso' => ['data', '2026-11-05', null],
            'cnpj com assinatura do cliente na linha de cima' => ['cnpj', "*#Jessé:*\n11.222.333/0001-81", '11.222.333/0001-81'],
            'cnpj dentro de uma frase' => ['cnpj', 'meu cnpj é 11.222.333/0001-81, obrigado', '11.222.333/0001-81'],
            'cnpj alfanumérico dentro de uma frase' => ['cnpj', 'segue: 12.abc.345/01de-35', '12.ABC.345/01DE-35'],
            'cpf com outros números na frase' => ['cpf', 'apto 12, cpf 11122233396', '111.222.333-96'],
            'cep com número de casa na frase' => ['cep', 'rua x 123 cep 01310100', '01310-100'],
            'duas linhas valem a primeira que vale' => ['cnpj', "11.222.333/0001-81\n11.222.333/0001-80", '11.222.333/0001-81'],
            'frase sem valor válido' => ['cnpj', 'não sei o cnpj agora', null],
            'email com assinatura do cliente na linha de cima' => ['email', "*#Ana:*\nana@exemplo.com", 'ana@exemplo.com'],
            'email dentro de uma frase' => ['email', 'meu email é ana@exemplo.com', 'ana@exemplo.com'],
            'email incompleto' => ['email', 'ana@', null],
            'numero com assinatura do cliente na linha de cima' => ['numero', "*#Ana:*\n42", '42'],
            'numero com letra' => ['numero', '4a', null],
            // Número solto numa frase é ambíguo ("são 2 notas, a 123"): o bot pergunta de novo em vez de guardar o primeiro.
            'numero dentro de uma frase' => ['numero', 'são 2 notas, a 123', null],
            'cnpj com resto 2 no 1º dígito' => ['cnpj', '00000000000191', '00.000.000/0001-91'],
            'cnpj com resto 0 no 1º dígito' => ['cnpj', '00000007000103', '00.000.007/0001-03'],
            'cnpj com resto 1 no 1º dígito' => ['cnpj', '00000009000100', '00.000.009/0001-00'],
            'cnpj com resto 3 no 1º e 0 no 2º' => ['cnpj', '00000002000180', '00.000.002/0001-80'],
            'cnpj com resto 4 no 1º e 1 no 2º' => ['cnpj', '00000004000170', '00.000.004/0001-70'],
            'cnpj com resto 5 no 1º e 2 no 2º' => ['cnpj', '00000006000169', '00.000.006/0001-69'],
            'cnpj quebrado em duas linhas vale como um só' => ['cnpj', "11.222.333/\n0001-81", '11.222.333/0001-81'],
            'cpf com 1º dígito calculado 10' => ['cpf', '00000000604', '000.000.006-04'],
            'cpf com 2º dígito calculado 10' => ['cpf', '00000001830', '000.000.018-30'],
            'data com 5 dígitos no ano' => ['data', '05/11/20267', null],
            'data com 3 dígitos no dia' => ['data', '105/11/2026', null],
            'numero com quebra de linha no fim' => ['numero', "42\n", '42'],
            'tipo desconhecido devolve o texto' => ['qualquer', '  oi  ', 'oi'],
        ];
    }

    #[DataProvider('cases')]
    public function test_parse(string $kind, string $text, ?string $expected): void
    {
        $this->assertSame($expected, Answers::parse($kind, $text));
    }
}
