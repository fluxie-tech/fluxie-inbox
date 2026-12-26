<?php

namespace Tests\Feature\Inbox;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Events\MessageStatusChanged;
use App\Events\TicketUpdated;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Inbox\OutboundStatus;
use App\Services\Waha\WahaRequestException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class OutboundStatusTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ticket = Ticket::factory()->create();
    }

    /** @param  array<string, mixed>  $attributes */
    private function outgoing(array $attributes = []): Message
    {
        return Message::factory()->create([
            'ticket_id' => $this->ticket->id,
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::PAINEL,
            'delivery_status' => null,
            'wa_message_id' => null,
            ...$attributes,
        ]);
    }

    public function test_enviada_confere_o_banco_antes_de_gravar_e_nao_rebaixa_o_que_o_ack_adiantou(): void
    {
        $message = $this->outgoing(['delivery_status' => DeliveryStatus::QUEUED]);
        Message::query()->whereKey($message->id)->update(['delivery_status' => DeliveryStatus::READ->value, 'wa_message_id' => 'DB1']);

        app(OutboundStatus::class)->sent($message, $this->ticket, ['id' => 'true_5516997524950@c.us_NOVO']);

        $this->assertSame(DeliveryStatus::READ, $message->fresh()?->delivery_status);
        $this->assertSame('DB1', $message->fresh()?->wa_message_id);
    }

    public function test_enviada_avisa_a_tela_e_registra_no_historico_do_ticket(): void
    {
        Event::fake([MessageStatusChanged::class, TicketUpdated::class]);
        $autor = User::factory()->create();
        $message = $this->outgoing(['author_user_id' => $autor->id]);

        app(OutboundStatus::class)->sent($message, $this->ticket, []);

        Event::assertDispatched(MessageStatusChanged::class);
        Event::assertDispatched(TicketUpdated::class);
        $evento = TicketEvent::query()->where('ticket_id', $this->ticket->id)->where('type', 'message_out')->sole();
        $this->assertSame($autor->id, $evento->actor_user_id);
        $this->assertSame(['message_id' => $message->id], $evento->payload);
    }

    public function test_deixar_na_fila_avisa_a_tela_so_quando_o_estado_muda(): void
    {
        Event::fake([MessageStatusChanged::class]);
        $nova = $this->outgoing();
        $jaNaFila = $this->outgoing(['delivery_status' => DeliveryStatus::QUEUED]);

        app(OutboundStatus::class)->park($jaNaFila);
        Event::assertNotDispatched(MessageStatusChanged::class);

        app(OutboundStatus::class)->park($nova);
        Event::assertDispatched(MessageStatusChanged::class);
        $this->assertSame(DeliveryStatus::QUEUED, $nova->fresh()?->delivery_status);
    }

    public function test_falha_comum_registra_a_mensagem_e_o_erro_no_log(): void
    {
        Log::spy();
        $message = $this->outgoing();

        try {
            app(OutboundStatus::class)->failed($message, new WahaRequestException(500, 'recipient is not on WhatsApp'));
            $this->fail('devia relançar o erro');
        } catch (WahaRequestException) {
        }

        Log::shouldHaveReceived('warning')->withArgs(fn (string $texto, array $contexto): bool => $contexto === ['message_id' => $message->id, 'erro' => 'recipient is not on WhatsApp'])->once();
        $this->assertSame(DeliveryStatus::FAILED, $message->fresh()?->delivery_status);
    }
}
