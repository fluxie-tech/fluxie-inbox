<?php

namespace Tests\Feature\Livewire;

use App\Enums\UserRole;
use App\Livewire\Settings\Company;
use App\Livewire\Settings\System;
use App\Models\User;
use App\Settings\UpdateSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsFormsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::ADMIN]);
    }

    /** O token do Coolify vai no cabeçalho para essa URL: sem https ele trafegaria aberto. */
    public function test_painel_do_coolify_so_aceita_https(): void
    {
        Livewire::actingAs($this->admin())->test(System::class)
            ->set('panelUrl', 'http://coolify.empresa.example')
            ->call('saveConnection')
            ->assertHasErrors('panelUrl');

        $this->assertNull(UpdateSettings::panelUrl());
    }

    public function test_o_aviso_de_salvo_some_ao_editar_de_novo(): void
    {
        Livewire::actingAs($this->admin())->test(Company::class)
            ->set('name', 'Fluxie')->call('save')->assertSet('saved', true)
            ->set('name', 'Fluxie Distribuidora')->assertSet('saved', false);
    }
}
