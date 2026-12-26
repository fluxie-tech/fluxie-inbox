<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\WahaEvent;
use App\Services\Inbox\CallReplyEcho;
use App\Services\Inbox\IngestMessage;
use App\Settings\CallSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

use function array_merge;
use function uniqid;

/** O caminho de entrada da mensagem do cliente: o que o evento, o ticket, a linha e o anúncio deixam para trás. */
class InboundIntakeTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function event(array $payload): WahaEvent
    {
        return WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $this->channel->id,
            'event' => 'message',
            'session' => 'main',
            'payload' => ['event' => 'message', 'session' => 'main', 'payload' => $payload],
            'received_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function inbound(array $extra = []): array
    {
        return array_merge([
            'id' => 'false_5516997524950@c.us_ABC',
            'from' => self::PEER,
            'fromMe' => false,
            'body' => 'Quero um orcamento',
            'timestamp' => now()->timestamp,
            'hasMedia' => false,
            '_data' => ['Info' => ['PushName' => 'Maria Souza']],
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function ingest(array $payload): ?Message
    {
        return app(IngestMessage::class)($this->event($payload));
    }

    public function test_mesma_mensagem_de_novo_nao_refaz_nada_do_que_a_primeira_vez_fez(): void
    {
        $first = $this->ingest($this->inbound());
        Queue::fake();

        $again = $this->ingest($this->inbound(['_data' => ['Info' => ['PushName' => 'Outro Nome']]]));

        $this->assertSame($first?->id, $again?->id);
        Queue::assertNothingPushed();
        $this->assertSame(1, Message::query()->count());
        $this->assertSame(1, TicketEvent::query()->where('type', 'message_in')->count());
    }

    public function test_mensagem_do_cliente_com_o_texto_de_uma_pendente_do_painel_nao_a_adota(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PEER]);
        $ticket = Ticket::factory()->create(['channel_id' => $this->channel->id, 'contact_id' => $contact->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $pending = Message::factory()->for($ticket)->create([
            'channel_id' => $this->channel->id,
            'contact_id' => $contact->id,
            'wa_message_id' => null,
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::PAINEL,
            'type' => 'text',
            'body' => 'Oi',
        ]);

        $message = $this->ingest($this->inbound(['body' => 'Oi']));

        $this->assertNotSame($pending->id, $message?->id);
        $this->assertSame(MessageDirection::IN, $message?->direction);
        $this->assertNull($pending->fresh()?->wa_message_id);
    }

    public function test_so_o_eco_sem_midia_do_texto_de_recusa_e_eco_de_ligacao(): void
    {
        $echo = ['id' => 'true_5516997524950@c.us_ECO', 'from' => '5516999990001@c.us', 'to' => self::PEER, 'timestamp' => now()->timestamp, 'fromMe' => true, 'source' => 'api', 'hasMedia' => false, 'body' => CallSettings::message()];

        $this->assertTrue(CallReplyEcho::matches($this->event($echo)));
        $this->assertFalse(CallReplyEcho::matches($this->event([...$echo, 'fromMe' => false])), 'o cliente escreveu o mesmo texto');
        $this->assertFalse(CallReplyEcho::matches($this->event([...$echo, 'hasMedia' => true])), 'mídia com o texto na legenda');
    }
}
