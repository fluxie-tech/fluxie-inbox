<?php

namespace Tests\Feature\Sla;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\WahaEvent;
use App\Services\Inbox\ApplyMessageChange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A reação do atendente a uma mensagem do cliente é resposta: zera a espera e o SLA. */
class ReactionSlaTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private Channel $channel;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'waiting_since' => now()->subMinutes(10),
            'sla_due_at' => now()->addMinutes(5),
            'first_human_reply_at' => null,
        ]);
    }

    private function target(MessageDirection $direction = MessageDirection::IN): Message
    {
        return Message::factory()->for($this->ticket)->create(['wa_message_id' => 'TARGET1', 'direction' => $direction]);
    }

    /** @param  array<string, mixed>  $extra */
    private function react(string $text, bool $fromMe = true, array $extra = []): void
    {
        $payload = ['id' => 'false_'.self::PEER.'_RX1', 'from' => self::PEER, 'fromMe' => $fromMe, 'timestamp' => now()->timestamp, 'reaction' => ['text' => $text, 'messageId' => 'true_'.self::PEER.'_TARGET1']];

        app(ApplyMessageChange::class)->reaction(WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $this->channel->id,
            'event' => 'message.reaction',
            'session' => 'main',
            'payload' => ['event' => 'message.reaction', 'session' => 'main', 'payload' => array_replace($payload, $extra)],
            'received_at' => now(),
        ]));
    }

    private function assertStillWaiting(): void
    {
        $this->assertNotNull($this->ticket->fresh()?->waiting_since);
        $this->assertNotNull($this->ticket->fresh()?->sla_due_at);
        $this->assertNull($this->ticket->fresh()?->first_human_reply_at);
    }

    public function test_reacao_do_atendente_a_mensagem_do_cliente_responde_a_espera(): void
    {
        Event::fake([TicketUpdated::class]);
        $this->target();

        $this->react('👍');

        $ticket = $this->ticket->fresh();
        $this->assertNull($ticket?->waiting_since);
        $this->assertNull($ticket?->sla_due_at);
        $this->assertNotNull($ticket?->first_human_reply_at);
        Event::assertDispatched(TicketUpdated::class);
    }

    public function test_reacao_do_cliente_nao_muda_o_ticket(): void
    {
        $this->target();

        $this->react('👍', false);

        $this->assertStillWaiting();
    }

    public function test_reacao_retirada_nao_muda_o_ticket(): void
    {
        $this->target();

        $this->react('');

        $this->assertStillWaiting();
    }

    public function test_reacao_a_mensagem_nossa_nao_muda_o_ticket(): void
    {
        $this->target(MessageDirection::OUT);

        $this->react('👍');

        $this->assertStillWaiting();
    }

    public function test_ticket_encerrado_nao_muda(): void
    {
        $this->ticket->update(['status' => TicketStatus::ENCERRADO]);
        $this->target();

        $this->react('👍');

        $this->assertStillWaiting();
    }

    public function test_reentrega_tardia_de_antes_da_espera_nao_responde(): void
    {
        $this->target();

        $this->react('👍', true, ['timestamp' => now()->subHour()->timestamp]);

        // `recordOutbound` marca `first_human_reply_at` mesmo em resposta antiga (como o eco tardio); a espera é que não fecha.
        $this->assertNotNull($this->ticket->fresh()?->waiting_since);
        $this->assertNotNull($this->ticket->fresh()?->sla_due_at);
    }

    /** @return array<string, array{mixed}> */
    public static function timestampsQueNaoSaoInstante(): array
    {
        return ['zero' => [0], 'negativo' => [-5], 'fração' => [0.5], 'fração em texto' => ['0.5'], 'texto com número' => ['5abc'], 'texto' => ['abc']];
    }

    #[DataProvider('timestampsQueNaoSaoInstante')]
    public function test_timestamp_que_nao_e_um_instante_positivo_nao_responde(mixed $timestamp): void
    {
        $this->target();

        $this->react('👍', true, ['timestamp' => $timestamp]);

        $this->assertStillWaiting();
    }

    public function test_reacao_sem_timestamp_nao_responde(): void
    {
        $this->target();

        $this->react('👍', true, ['timestamp' => null]);

        $this->assertStillWaiting();
    }
}
