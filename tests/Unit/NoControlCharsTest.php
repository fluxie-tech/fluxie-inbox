<?php

namespace Tests\Unit;

use App\Rules\NoControlChars;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NoControlCharsTest extends TestCase
{
    /** @return array<string, array{string, bool, bool}> texto, com quebras permitidas, esperado */
    public static function textos(): array
    {
        return [
            'texto comum' => ['Ana Souza', false, true],
            'quebra de linha recusada por padrão' => ["a\nb", false, false],
            'tab recusado por padrão' => ["a\tb", false, false],
            'quebra de linha aceita quando permitida' => ["a\nb\r\tc", true, true],
            'nulo recusado mesmo com quebras' => ["a\0b", true, false],
            'DEL recusado' => ["a\x7Fb", true, false],
            'marca de direção recusada' => ["a\u{202E}b", true, false],
            'isolado de direção recusado' => ["a\u{2066}b", false, false],
        ];
    }

    #[DataProvider('textos')]
    public function test_is_clean(string $texto, bool $comQuebras, bool $esperado): void
    {
        $this->assertSame($esperado, NoControlChars::isClean($texto, $comQuebras));
    }

    public function test_sem_o_segundo_argumento_quebra_de_linha_nao_passa(): void
    {
        $this->assertFalse(NoControlChars::isClean("a\nb"));
    }

    public function test_a_regra_falha_com_a_mensagem_e_aceita_o_que_nao_e_texto(): void
    {
        $erros = [];
        $fail = function (string $mensagem) use (&$erros): void {
            $erros[] = $mensagem;
        };

        (new NoControlChars)->validate('nome', "a\nb", $fail);
        (new NoControlChars(allowNewlines: true))->validate('nome', "a\nb", $fail);
        (new NoControlChars)->validate('nome', 123, $fail);

        $this->assertSame(['O campo :attribute tem caracteres que não podem ser usados.'], $erros);
    }
}
