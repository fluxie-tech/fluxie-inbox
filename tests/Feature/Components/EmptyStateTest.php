<?php

namespace Tests\Feature\Components;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function preg_replace;
use function strip_tags;
use function trim;

class EmptyStateTest extends TestCase
{
    /** @return array<string, array{string, list<string>, list<string>}> */
    public static function cenarios(): array
    {
        return [
            'título e descrição' => ['<x-empty-state title="Nenhum contato" description="Cadastre o primeiro." />', ['Nenhum contato', 'Cadastre o primeiro.'], []],
            'sem descrição' => ['<x-empty-state title="Nada por aqui" />', ['Nada por aqui'], ['Cadastre']],
            'com ação' => ['<x-empty-state title="Nada"><x-slot:action><a href="#">Criar</a></x-slot:action></x-empty-state>', ['Nada', 'Criar'], []],
            'sem ação' => ['<x-empty-state title="Nada" />', ['Nada'], ['Criar']],
            'compacto' => ['<x-empty-state title="Fila vazia" compact />', ['Fila vazia'], []],
        ];
    }

    /**
     * @param  list<string>  $ve
     * @param  list<string>  $naoVe
     */
    #[DataProvider('cenarios')]
    public function test_mostra_so_o_texto_que_recebeu(string $blade, array $ve, array $naoVe): void
    {
        $texto = trim(preg_replace('/\s+/', ' ', strip_tags($this->blade($blade))));

        foreach ($ve as $s) {
            $this->assertStringContainsString($s, $texto);
        }
        foreach ($naoVe as $s) {
            $this->assertStringNotContainsString($s, $texto);
        }
    }
}
