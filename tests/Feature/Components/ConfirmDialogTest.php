<?php

namespace Tests\Feature\Components;

use Tests\TestCase;

/** O diálogo de confirmação do app (no lugar do `confirm()` do navegador). */
class ConfirmDialogTest extends TestCase
{
    public function test_o_dialogo_tem_nome_descricao_e_cancelar(): void
    {
        $this->blade('<x-confirm-dialog />')
            ->assertSee('aria-labelledby="confirm-dialog-title"', false)
            ->assertSee('aria-describedby="confirm-dialog-text"', false)
            ->assertSee('Cancelar');
    }
}
