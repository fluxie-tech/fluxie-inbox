<?php

namespace Tests\Feature\Livewire;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeyboardShortcutsTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_novo_comeca_com_os_atalhos_ligados(): void
    {
        $this->assertTrue(User::factory()->create()->fresh()->keyboard_shortcuts);
    }
}
