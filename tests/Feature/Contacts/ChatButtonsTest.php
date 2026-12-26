<?php

namespace Tests\Feature\Contacts;

use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
