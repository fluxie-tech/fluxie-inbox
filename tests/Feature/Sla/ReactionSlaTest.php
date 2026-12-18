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

use function array_replace;
use function uniqid;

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

    /** @return array<string, array{string, bool, MessageDirection, TicketStatus, array<string, mixed>}> texto, fromMe, direção da mensagem reagida, status do ticket, campos trocados no payload */
    public static function reacoesQueNaoRespondem(): array
    {
        $em = TicketStatus::EM_ATENDIMENTO;
        $in = MessageDirection::IN;

        return [
            'reação do cliente' => ['👍', false, $in, $em, []],
            'reação retirada' => ['', true, $in, $em, []],
            'reação a mensagem nossa' => ['👍', true, MessageDirection::OUT, $em, []],
            'ticket encerrado' => ['👍', true, $in, TicketStatus::ENCERRADO, []],
            'sem timestamp' => ['👍', true, $in, $em, ['timestamp' => null]],
        ];
    }

    /** @param  array<string, mixed>  $extra */
    #[DataProvider('reacoesQueNaoRespondem')]
    public function test_reacao_que_nao_e_resposta_do_atendente_nao_muda_o_ticket(string $text, bool $fromMe, MessageDirection $direction, TicketStatus $status, array $extra): void
    {
        $this->ticket->update(['status' => $status]);
        $this->target($direction);

        $this->react($text, $fromMe, $extra);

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
}
