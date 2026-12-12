<?php

namespace Tests\Feature\Layout;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A janela "Nova conversa" mora no layout: abre de qualquer tela autenticada, inclusive pela paleta Ctrl+K. */
class NewConversationInLayoutTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function telas(): array
    {
        return [
            'Fila' => ['inbox'],
            'Contatos' => ['contatos'],
            'Histórico' => ['historico'],
            'Relatórios' => ['relatorios'],
        ];
    }

    #[DataProvider('telas')]
    public function test_a_tela_monta_a_nova_conversa_pelo_layout(string $route): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $this->actingAs($admin)->get(route($route))->assertOk()->assertSeeLivewire('inbox.new-conversation');
    }
}
