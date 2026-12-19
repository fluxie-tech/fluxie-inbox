<?php

namespace Tests\Unit\Bot;

use App\Services\Bot\Vars;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VarsTest extends TestCase
{
    /** @return array<string, array{int|null, bool, string, string}> */
    public static function waitCases(): array
    {
        return [
            'zero vira 1 min' => [0, true, '', 'cerca de 1 min'],
            '1 s' => [1, true, '', 'cerca de 1 min'],
            '60 s' => [60, true, '', 'cerca de 1 min'],
            '61 s sobe para 5 min' => [61, true, '', 'cerca de 5 min'],
            '300 s' => [300, true, '', 'cerca de 5 min'],
            '301 s sobe para 10 min' => [301, true, '', 'cerca de 10 min'],
            '600 s' => [600, true, '', 'cerca de 10 min'],
            '900 s' => [900, true, '', 'cerca de 15 min'],
            '1800 s' => [1800, true, '', 'cerca de 30 min'],
            '3600 s' => [3600, true, '', 'cerca de 1 hora'],
            '3601 s' => [3601, true, '', 'mais de 1 hora'],
            'aberto sem dados' => [null, true, '', 'em breve'],
            'fechado com rótulo' => [null, false, 'amanhã às 8h', 'a partir de amanhã às 8h'],
            'fechado sem rótulo' => [null, false, '', 'em breve'],
            'fechado ignora o número' => [120, false, 'hoje às 14h', 'a partir de hoje às 14h'],
        ];
    }

    #[DataProvider('waitCases')]
    public function test_espera_vira_o_texto_do_degrau_para_cima(?int $seconds, bool $open, string $nextOpening, string $expected): void
    {
        $this->assertSame($expected, Vars::wait($seconds, $open, $nextOpening));
    }

    public function test_render_troca_a_chave_sem_diferenciar_maiusculas_e_deixa_a_desconhecida(): void
    {
        $vars = ['nome' => 'Ana', 'fila' => '3', 'hora' => fn (): string => '10h'];

        $this->assertSame('Oi Ana, Ana, 3 na fila, 10h, {{outra}}', Vars::render('Oi {{NOME}}, {{ nome }}, {{fila}} na fila, {{hora}}, {{outra}}', $vars));
    }
}
