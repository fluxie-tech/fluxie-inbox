<?php

namespace Tests\Feature\Components;

use Tests\TestCase;

class PanelTest extends TestCase
{
    public function test_painel_mostra_titulo_subtitulo_acoes_e_corpo_nessa_ordem(): void
    {
        $this->blade('<x-panel title="Conexão" subtitle="Estado do canal"><x-slot:actions><button>Editar</button></x-slot:actions><p>Corpo do painel</p></x-panel>')
            ->assertSeeTextInOrder(['Conexão', 'Estado do canal', 'Editar', 'Corpo do painel']);
    }
}
