<?php

namespace Tests\Feature\Livewire;

use App\Enums\QueueDensity;
use App\Livewire\Account\QueueDensity as QueueDensityComponent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QueueDensityTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_novo_comeca_confortavel(): void
    {
        $this->assertSame(QueueDensity::CONFORTAVEL, User::factory()->create()->fresh()->queue_density);
    }

    public function test_escolher_compacto_grava_na_conta_e_avisa_a_fila(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(QueueDensityComponent::class)
            ->set('density', 'compacto')
            ->assertDispatched('queue-density-changed', density: 'compacto');

        $this->assertSame(QueueDensity::COMPACTO, $user->fresh()->queue_density);
    }

    public function test_valor_fora_do_enum_nao_grava_e_volta_ao_salvo(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(QueueDensityComponent::class)
            ->set('density', 'xx')
            ->assertSet('density', 'confortavel')
            ->assertNotDispatched('queue-density-changed');

        $this->assertSame(QueueDensity::CONFORTAVEL, $user->fresh()->queue_density);
    }

    public function test_o_menu_da_pagina_mostra_o_grupo_fila_abaixo_de_sistema(): void
    {
        $this->actingAs(User::factory()->create())->get(route('profile.edit'))
            ->assertSeeInOrder(['Sistema', 'Fila', 'Compacto', 'Confortável']);
    }
}
