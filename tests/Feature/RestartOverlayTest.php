<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestartOverlayTest extends TestCase
{
    use RefreshDatabase;

    public function test_telas_logadas_trazem_o_aviso_de_reinicio_escondido(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]));

        foreach (['inbox', 'configuracoes.sistema'] as $rota) {
            $this->get(route($rota))
                ->assertOk()
                ->assertSee('data-restart-overlay hidden', false)
                ->assertSee('role="status" aria-live="polite"', false)
                ->assertSee('Reiniciando o sistema. A página volta sozinha.')
                ->assertDontSee('data-update-lost', false);
        }
    }
}
