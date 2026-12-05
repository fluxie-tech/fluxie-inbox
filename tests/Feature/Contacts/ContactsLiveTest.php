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

    public function test_etiqueta_renomeada_aparece_na_lista_com_o_evento(): void
    {
        $tag = Tag::factory()->contato()->create(['name' => 'Antiga']);
        Contact::factory()->create()->tags()->attach($tag);
        $page = $this->page()->assertSee('Antiga');
        $tag->update(['name' => 'Renomeada']);

        $result = $page->dispatch('echo-private:inbox,.tags.changed')->assertSee('Renomeada')->assertDontSee('Antiga');
        $this->assertArrayHasKey('html', $result->effects);
    }

    public function test_filtro_de_etiqueta_apagada_ou_que_deixou_de_ser_do_contato_some_com_o_evento(): void
    {
        Contact::factory()->create(['name' => 'Zeca Novo']);
        $apagada = Tag::factory()->contato()->create();
        $trocada = Tag::factory()->contato()->create();

        $page = $this->page()->set('tagId', $apagada->id);
        $apagada->delete();
        $page->dispatch('echo-private:inbox,.tags.changed')->assertSet('tagId', null)->assertSee('Zeca Novo');

        $page->set('tagId', $trocada->id);
        $trocada->update(['scope' => 'conversa']);
        $page->dispatch('echo-private:inbox,.tags.changed')->assertSet('tagId', null);
    }

    public function test_url_com_etiqueta_apagada_abre_sem_filtro(): void
    {
        Contact::factory()->create(['name' => 'Zeca Novo']);
        $tag = Tag::factory()->contato()->create();
        $id = $tag->id;
        $tag->delete();

        Livewire::withQueryParams(['etiqueta' => $id])->actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Index::class)
            ->assertSet('tagId', null)->assertSee('Zeca Novo');
    }

    public function test_busca_etiqueta_e_pagina_seguem_iguais_depois_do_evento(): void
    {
        $tag = Tag::factory()->create(['scope' => 'contato']);
        $contacts = collect(range(1, 26))->map(function (int $i) use ($tag): Contact {
            $contact = Contact::factory()->create(['name' => sprintf('Ana %02d', $i)]);
            $contact->tags()->attach($tag);

            return $contact;
        });
        $page = $this->page()->set('search', 'a')->set('tagId', $tag->id)->call('gotoPage', 2)
            ->assertSee('Ana 26')->assertDontSee('Ana 01');

        $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $contacts->first()->id])
            ->assertSet('search', 'a')
            ->assertSet('tagId', $tag->id)
            ->assertSet('paginators.page', 2)
            ->assertSee('Ana 26')
            ->assertDontSee('Ana 01');
    }

    public function test_contact_updated_de_contato_fora_da_busca_nao_redesenha(): void
    {
        Contact::factory()->create(['name' => 'Zeca Antigo']);
        $ana = Contact::factory()->create(['name' => 'Ana']);
        $page = $this->page()->set('search', 'Zeca');

        $this->assertArrayNotHasKey('html', $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $ana->id])->effects);
        $this->assertArrayNotHasKey('html', $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => 'abc'])->effects);

        $novo = Contact::factory()->create(['name' => 'Zeca Novo']);
        $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $novo->id])->assertSee('Zeca Novo');
    }

    public function test_contact_updated_do_contato_da_gaveta_redesenha_mesmo_fora_do_filtro(): void
    {
        $ana = Contact::factory()->create(['name' => 'Ana']);
        $page = $this->page()->call('select', $ana->id)->set('search', 'Zeca');

        $this->assertArrayHasKey('html', $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $ana->id])->effects);
    }

    public function test_contato_renomeado_para_fora_da_busca_some_da_lista(): void
    {
        $contact = Contact::factory()->create(['name' => 'Zeca Velho']);
        $page = $this->page()->set('search', 'Zeca')->assertSee('Zeca Velho');

        $contact->update(['name' => 'Ana Nova']);
        $result = $page->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $contact->id]);

        $this->assertArrayHasKey('html', $result->effects);
        $result->assertDontSee('Ana Nova')->assertDontSee('Zeca Velho');
    }

    public function test_reconexao_tambem_re_renderiza(): void
    {
        $page = $this->page();
        Contact::factory()->create(['name' => 'Beto Novo']);

        $page->assertDontSee('Beto Novo')->dispatch('realtime-reconnected')->assertSee('Beto Novo');
    }
}
