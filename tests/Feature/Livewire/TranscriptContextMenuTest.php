<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** O botão direito na conversa (resources/js/conversation-context-menu.js): o que a view precisa oferecer ao componente Alpine. */
class TranscriptContextMenuTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Ticket, 2: Message} */
    private function conversa(): array
    {
        $me = User::factory()->create(['role' => UserRole::ADMIN]);
        $ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $me->id,
        ]);
        $message = Message::factory()->for($ticket)->create(['body' => 'Bom dia', 'wa_message_id' => 'W1']);

        return [$me, $ticket, $message];
    }

    public function test_bolha_com_menu_leva_o_id_e_aceita_foco(): void
    {
        [$me, $ticket, $message] = $this->conversa();

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertMatchesRegularExpression('/<div[^>]*data-message-menu="'.$message->id.'"[^>]*tabindex="-1"|<div[^>]*tabindex="-1"[^>]*data-message-menu="'.$message->id.'"/', $html);
    }

    public function test_bolha_apagada_nao_tem_menu_nem_marcador(): void
    {
        [$me, $ticket, $message] = $this->conversa();
        $message->update(['revoked_at' => now()]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringNotContainsString('data-message-menu=', $html);
    }

    public function test_historico_nao_tem_menu_nem_barra_da_mensagem(): void
    {
        [$me, $ticket] = $this->conversa();
        $this->actingAs($me);

        $html = $this->renderTranscript($ticket->messages()->get(), $ticket->id);

        $this->assertStringNotContainsString('data-testid="quick-react-bar"', $html);
        $this->assertStringNotContainsString('data-message-menu=', $html, 'histórico é só leitura: bolha sem menu, editar, apagar nem reagir');
        $this->assertStringContainsString('Bom dia', $html);
    }
}
