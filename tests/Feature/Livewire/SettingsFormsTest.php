<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Settings\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsFormsTest extends TestCase
{
    use RefreshDatabase;

    public function test_o_aviso_de_salvo_some_ao_editar_de_novo(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Company::class)
            ->set('name', 'Fluxie')->call('save')->assertSet('saved', true)
            ->set('name', 'Fluxie Distribuidora')->assertSet('saved', false);
    }
}
