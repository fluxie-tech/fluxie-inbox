<?php

namespace Tests\Feature\Layout;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A folha "Mais" do celular diz quem está logado, troca o tema ali mesmo e deixa o "Sair" separado dos destinos. */
class MoreSheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_folha_mais_tem_quem_esta_logado_o_tema_e_o_sair_por_ultimo(): void
    {
        $user = User::factory()->supervisor()->create(['name' => 'Paula Souza']);

        $this->actingAs($user)->get(route('contatos'))->assertOk()
            ->assertSeeInOrder(['data-test="more-identity"', 'Paula Souza', $user->role->label(), 'data-test="more-theme"', 'data-test="more-logout"'], false)
            ->assertSee('value="dark"', false);
    }
}
