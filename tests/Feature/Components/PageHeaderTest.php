<?php

namespace Tests\Feature\Components;

use Tests\TestCase;

class PageHeaderTest extends TestCase
{
    public function test_cabecalho_mostra_titulo_subtitulo_e_acoes_nessa_ordem(): void
    {
        $this->blade('<x-page-header title="Equipe" subtitle="Quem atende"><button>Convidar</button></x-page-header>')
            ->assertSeeTextInOrder(['Equipe', 'Quem atende', 'Convidar']);
    }
}
