<?php

namespace Tests\Feature\Layout;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_paginas_pessoais_mostram_minha_conta_com_as_quatro_abas_em_portugues(): void
    {
        $this->actingAs(User::factory()->create())->get(route('profile.edit', absolute: false))
            ->assertOk()
            ->assertSeeInOrder(['Minha conta', 'Sair'])
            ->assertSee(['Perfil', 'Segurança', 'Aparência', 'Meus alertas'])
            ->assertDontSee(['Manage your profile and account settings', 'Log out']);
    }
}
