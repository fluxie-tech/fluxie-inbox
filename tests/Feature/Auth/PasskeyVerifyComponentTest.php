<?php

namespace Tests\Feature\Auth;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasskeyVerifyComponentTest extends TestCase
{
    /** @return array<string, array{string, list<string>}> atributo do componente, ordem esperada dos textos */
    public static function ordens(): array
    {
        return [
            'divisor depois do botão (Confirmar senha)' => ['', ['Confirmar com chave', 'Ou confirme com a senha']],
            'divisor antes do botão (Entrar)' => ['separator-first', ['Ou confirme com a senha', 'Confirmar com chave']],
        ];
    }

    /** @param list<string> $ordem */
    #[DataProvider('ordens')]
    public function test_o_divisor_vem_antes_ou_depois_do_botao_conforme_a_prop(string $atributo, array $ordem): void
    {
        $this->blade('<x-passkey-verify label="Confirmar com chave" separator="Ou confirme com a senha" '.$atributo.' />')
            ->assertSeeInOrder($ordem);
    }
}
