<?php

namespace Tests\Feature\Contacts;

use App\Livewire\Contacts\ContactCard;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChatButtonsTest extends TestCase
{
    use RefreshDatabase;

    private const MOTIVO = 'Sem telefone: só dá para conversar com quem tem número de WhatsApp';

    /** O evento que o botão dispara tem prova no destino (NewConversationModalTest); aqui só a regra de quem pode conversar. */
    #[DataProvider('contatos')]
    public function test_so_contato_com_telefone_de_whatsapp_inicia_conversa(?string $waId, ?string $lid, bool $conversa): void
    {
        $contact = Contact::factory()->create(['wa_id' => $waId, 'lid' => $lid]);

        $view = $this->blade("@include('livewire.contacts.chat-button', ['contact' => \$contact])", ['contact' => $contact]);

        $conversa ? $view->assertDontSee(self::MOTIVO) : $view->assertSee(self::MOTIVO);
    }

    /** @return array<string, array{?string, ?string, bool}> */
    public static function contatos(): array
    {
        return [
            'com telefone de WhatsApp' => ['5516999999999@c.us', null, true],
            'só com lid' => [null, '12345@lid', false],
        ];
    }

    public function test_ficha_do_historico_conversa_mas_nao_edita(): void
    {
        $contact = Contact::factory()->create(['wa_id' => '5516999999999@c.us']);
        $me = User::factory()->create();

        Livewire::actingAs($me)->test(ContactCard::class, ['contactId' => $contact->id, 'compact' => true])
            ->assertSee('Editar contato');
        Livewire::actingAs($me)->test(ContactCard::class, ['contactId' => $contact->id, 'compact' => true, 'readonly' => true])
            ->assertSee('Conversar')
            ->assertDontSee('Editar contato');
    }
}
