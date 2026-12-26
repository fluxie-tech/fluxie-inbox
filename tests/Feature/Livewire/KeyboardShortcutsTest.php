<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Account\KeyboardShortcuts;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KeyboardShortcutsTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_novo_comeca_com_os_atalhos_ligados(): void
    {
        $this->assertTrue(User::factory()->create()->fresh()->keyboard_shortcuts);
    }

    public function test_ligar_e_desligar_grava_na_conta(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(KeyboardShortcuts::class)->set('enabled', false);
        $this->assertFalse($user->fresh()->keyboard_shortcuts);

        Livewire::actingAs($user->fresh())->test(KeyboardShortcuts::class)->assertSet('enabled', false)->set('enabled', true);
        $this->assertTrue($user->fresh()->keyboard_shortcuts);
    }
}
