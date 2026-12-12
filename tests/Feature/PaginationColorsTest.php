<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Contacts\Index;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A paginação das listas do app troca de página pelo componente. */
class PaginationColorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_proxima_pagina_funciona_pelo_componente(): void
    {
        Contact::factory()->count(30)->create();
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $page = Livewire::actingAs($admin)->test(Index::class)->assertSet('paginators.page', 1)->call('nextPage')->assertSet('paginators.page', 2);
        $page->call('previousPage')->assertSet('paginators.page', 1)->call('gotoPage', 2)->assertSet('paginators.page', 2);
    }
}
