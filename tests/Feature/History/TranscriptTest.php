<?php

namespace Tests\Feature\History;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\UserRole;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\SendFailure;
use App\Support\TicketEventText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class TranscriptTest extends TestCase
{
    use RefreshDatabase;

    private function render(): string
    {
        $user = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $this->actingAs($user);

        $ticket = Ticket::factory()->create();
        Message::factory()->for($ticket)->create([
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::PAINEL,
            'author_user_id' => $user->id,
            'wa_message_id' => null,
            'body' => 'Segue a cotacao',
            'delivery_status' => DeliveryStatus::FAILED,
            'failure_code' => SendFailure::EXPIRED,
            'failure_reason' => 'Expirou',
        ]);

        return $this->renderTranscript($ticket->messages()->get(), $ticket->id);
    }

    public function test_modo_leitura_mostra_a_mensagem_mas_nao_o_tentar_de_novo(): void
    {
        $readonly = $this->render();

        $this->assertStringContainsString('Segue a cotacao', $readonly);
        $this->assertStringContainsString('Expirou', $readonly);
        $this->assertStringNotContainsString('Tentar de novo', $readonly);
    }

    public function test_modo_leitura_sem_mensagem_mostra_o_estado_vazio(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]));
        $ticket = Ticket::factory()->create();

        $html = $this->renderTranscript($ticket->messages()->get(), $ticket->id);

        $this->assertStringContainsString('Nenhuma mensagem neste atendimento ainda.', $html);
    }

    public function test_modo_leitura_so_com_evento_de_sistema_mostra_o_estado_vazio(): void
    {
        $user = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $this->actingAs($user);
        $ticket = Ticket::factory()->create();
        $evento = $this->ticketEvent($ticket, 'claimed', now(), $user)->load('actor');

        $html = $this->renderTranscript($ticket->messages()->get(), $ticket->id, new Collection([$evento]));

        $this->assertStringContainsString('Nenhuma mensagem neste atendimento ainda.', $html);
        $this->assertStringContainsString($user->name.' assumiu', $html);
    }

    public function test_estado_vazio_ocupa_a_area_e_fica_no_centro(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]));
        $ticket = Ticket::factory()->create();

        $html = $this->renderTranscript($ticket->messages()->get(), $ticket->id);

        // O estado vazio vive num contêiner que cresce (`flex-1`) e centraliza na vertical; a coluna de leitura é quem dá a altura.
        $this->assertMatchesRegularExpression('/<div\s+class="[^"]*(?<![\w-])flex-1(?![\w-])[^"]*(?<![\w-])justify-center(?![\w-])[^"]*"\s+x-data="conversationContextMenu"/', $html);
    }

    public function test_com_mensagens_o_contenedor_da_conversa_nao_centraliza(): void
    {
        $html = $this->render();

        $this->assertDoesNotMatchRegularExpression('/justify-center[^>]*x-data="conversationContextMenu"/', $html);
    }

    public function test_event_text_rotula_o_encerramento(): void
    {
        $this->assertSame('Encerrado', TicketEventText::label('closed'));
        $this->assertSame('tipo_novo', TicketEventText::label('tipo_novo'));
    }
}
