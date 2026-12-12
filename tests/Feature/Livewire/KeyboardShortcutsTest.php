<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Account\KeyboardShortcuts;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class KeyboardShortcutsTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_novo_comeca_com_os_atalhos_ligados(): void
    {
        $this->assertTrue(User::factory()->create()->fresh()->keyboard_shortcuts);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_ligar_e_desligar_grava_na_conta(bool $on): void
    {
        $user = User::factory()->create();
        $user->forceFill(['keyboard_shortcuts' => ! $on])->save();

        Livewire::actingAs($user)->test(KeyboardShortcuts::class)->set('enabled', $on);

        $this->assertSame($on, $user->fresh()->keyboard_shortcuts);
    }

    public function test_abre_com_o_valor_gravado_na_conta(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['keyboard_shortcuts' => false])->save();

        Livewire::actingAs($user)->test(KeyboardShortcuts::class)->assertSet('enabled', false);
    }

    public function test_sem_usuario_autenticado_nao_grava(): void
    {
        $user = User::factory()->create();

        Livewire::test(KeyboardShortcuts::class)->set('enabled', false);

        $this->assertTrue($user->fresh()->keyboard_shortcuts);
    }
}
