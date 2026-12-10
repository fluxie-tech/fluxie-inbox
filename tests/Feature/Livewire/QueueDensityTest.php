<?php

namespace Tests\Feature\Livewire;

use App\Enums\QueueDensity;
use App\Enums\UserRole;
use App\Livewire\Account\QueueDensity as QueueDensityComponent;
use App\Livewire\Inbox\Queue;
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

    public function test_alternar_troca_a_densidade_nos_dois_sentidos_e_grava_na_conta(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(QueueDensityComponent::class)
            ->call('toggle')
            ->assertSet('density', 'compacto')
            ->assertDispatched('queue-density-changed', density: 'compacto');
        $this->assertSame(QueueDensity::COMPACTO, $user->fresh()->queue_density);

        Livewire::actingAs($user->fresh())->test(QueueDensityComponent::class)
            ->call('toggle')
            ->assertSet('density', 'confortavel')
            ->assertDispatched('queue-density-changed', density: 'confortavel');
        $this->assertSame(QueueDensity::CONFORTAVEL, $user->fresh()->queue_density);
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

    public function test_abre_com_a_densidade_gravada_na_conta(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['queue_density' => QueueDensity::COMPACTO])->save();

        Livewire::actingAs($user)->test(QueueDensityComponent::class)->assertSet('density', 'compacto');
    }

    public function test_sem_usuario_autenticado_nao_grava_nem_avisa_a_fila(): void
    {
        $user = User::factory()->create();

        Livewire::test(QueueDensityComponent::class)
            ->assertSet('density', 'confortavel')
            ->set('density', 'compacto')
            ->assertSet('density', 'confortavel')
            ->assertNotDispatched('queue-density-changed');

        $this->assertSame(QueueDensity::CONFORTAVEL, $user->fresh()->queue_density);
    }

    public function test_a_densidade_fica_so_no_cabecalho_da_fila(): void
    {
        $user = User::factory()->create(['role' => UserRole::ADMIN]);

        Livewire::actingAs($user)->test(Queue::class)->assertSeeLivewire(QueueDensityComponent::class);
        $this->actingAs($user)->get(route('profile.edit'))->assertDontSeeLivewire(QueueDensityComponent::class);
    }
}
