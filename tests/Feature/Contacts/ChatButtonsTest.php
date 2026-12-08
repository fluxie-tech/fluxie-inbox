<?php

namespace Tests\Feature\Contacts;

use App\Enums\UserRole;
use App\Livewire\Contacts\ContactCard;
use App\Livewire\Contacts\Index;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ChatButtonsTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
    }

    public function test_lista_de_contatos_tem_conversar_e_a_janela(): void
    {
        $contact = Contact::factory()->create(['wa_id' => '5516999999999@c.us']);

        Livewire::actingAs($this->me)->test(Index::class)
            ->assertSee('Conversar')
            ->assertSeeLivewire('inbox.new-conversation');
    }

    public function test_contato_so_com_lid_tem_o_botao_desabilitado_com_o_motivo(): void
    {
        $contact = Contact::factory()->create(['wa_id' => null, 'lid' => '12345@lid']);

        Livewire::actingAs($this->me)->test(Index::class)
            ->assertSee('Sem telefone');
    }

    public function test_ficha_compacta_completa_e_do_historico_tem_conversar(): void
    {
        $contact = Contact::factory()->create(['wa_id' => '5516999999999@c.us']);

        Livewire::actingAs($this->me)->test(ContactCard::class, ['contactId' => $contact->id, 'compact' => true])
            ->assertSee('Conversar');

        Livewire::actingAs($this->me)->test(ContactCard::class, ['contactId' => $contact->id])
            ->assertSee('Conversar');

        // O Histórico (somente leitura) também conversa com o contato; só não edita.
        Livewire::actingAs($this->me)->test(ContactCard::class, ['contactId' => $contact->id, 'compact' => true, 'readonly' => true])
            ->assertSee('Conversar')
            ->assertDontSee('Editar contato');
    }
}
