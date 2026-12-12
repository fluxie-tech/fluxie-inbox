<?php

namespace Tests\Feature\Components;

use Tests\TestCase;

class PopoverTest extends TestCase
{
    private function html(): string
    {
        return $this->blade('<x-popover id="pop-x" label="Filtros do teste"><x-slot:trigger><button type="button" data-popover-trigger x-on:click="toggle" aria-controls="pop-x">Abrir</button></x-slot:trigger><input name="campo"></x-popover>')->__toString();
    }

    public function test_o_painel_e_um_dialogo_nomeado_ligado_ao_botao(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('aria-label="Filtros do teste"', $html);
    }
}
