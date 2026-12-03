<?php

namespace Tests\Feature\Contacts;

use App\Enums\UserRole;
use App\Livewire\Contacts\Index;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Contatos relê o banco quando o websocket avisa, sem mexer em busca, etiqueta, página nem ficha aberta. */
class ContactsLiveTest extends TestCase
{
    use RefreshDatabase;

    private function page()
    {
        return Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Index::class);
    }

    public function test_contato_criado_depois_de_montar_aparece(): void
    {
        $page = $this->page();
        $contact = Contact::factory()->create(['name' => 'Zeca Novo']);

        $page->assertDontSee('Zeca Novo')
            ->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $contact->id])
            ->assertSee('Zeca Novo');
    }

    public function test_busca_etiqueta_e_pagina_seguem_iguais_depois_do_evento(): void
    {
        $tag = Tag::factory()->create(['scope' => 'contato']);
        $page = $this->page()->set('search', 'a')->set('tagId', $tag->id)->call('gotoPage', 2);

        $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => 1])
            ->assertSet('search', 'a')
            ->assertSet('tagId', $tag->id)
            ->assertSet('paginators.page', 2);
    }

    public function test_reconexao_tambem_re_renderiza(): void
    {
        $page = $this->page();
        Contact::factory()->create(['name' => 'Beto Novo']);

        $page->assertDontSee('Beto Novo')->dispatch('realtime-reconnected')->assertSee('Beto Novo');
    }
}
