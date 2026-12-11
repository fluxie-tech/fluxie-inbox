<?php

namespace Tests\Feature\Components;

use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class EmptyStateScreensTest extends TestCase
{
    public function test_contatos_vazio_usa_estado_vazio_e_esqueleto_na_busca(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('contacts.index')
            ->assertSee('Nenhum contato encontrado.')
            ->assertSeeHtml('data-skeleton')
            ->assertSeeHtml('wire:loading.delay')
            ->assertDontSeeHtml('wire:loading.delay.block')
            ->assertSeeHtml('grid-cols-[minmax(0,1fr)]')
            ->assertSeeHtml('wire:target="search"');
    }

    public function test_historico_vazio_usa_estado_vazio_e_esqueleto_nos_filtros(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('history.index')
            ->assertSee('Nenhum ticket encerrado com esses filtros.')
            ->assertSeeHtml('data-skeleton')
            ->assertSeeHtml('wire:loading.delay')
            ->assertDontSeeHtml('wire:loading.delay.block')
            ->assertSeeHtml('wire:loading.remove.delay')
            ->assertSeeHtml('wire:target="q,$refresh,clearFilters"');
    }
}
