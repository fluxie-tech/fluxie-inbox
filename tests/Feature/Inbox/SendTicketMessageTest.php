<?php

namespace Tests\Feature\Inbox;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Jobs\SendTicketMessageJob;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WahaEvent;
use App\Services\Inbox\IngestMessage;
use App\Services\Inbox\OutgoingMessages;
use App\Services\Inbox\SendFailure;
use App\Services\Inbox\SendTicketMessage;
use App\Services\Waha\WahaRequestException;
use App\Support\WaMessageId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use RuntimeException;
use Tests\TestCase;

use function str_ends_with;
use function strtotime;

class SendTicketMessageTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private const SENT_ID = 'true_5516997524950@c.us_SENT';

    private Channel $channel;

    private Ticket $ticket;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Queue::fake();
        Http::preventStrayRequests();
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);

        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->ticket = Ticket::factory()
            ->for(Contact::factory()->create(['wa_id' => self::PEER]))
            ->for($this->channel)
            ->create();
        $this->author = User::factory()->create();
    }

    private function send(string $text = 'Segue o orcamento'): Message
    {
        $message = app(OutgoingMessages::class)->create($this->ticket, $this->author, $text);
        app(SendTicketMessage::class)->deliver($message);

        return $message;
    }

    public function test_aviso_do_encerramento_automatico_parado_na_fila_nao_sai_para_chamado_ja_encerrado(): void
    {
        Http::fake();
        $this->ticket->update(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);
        $warning = app(OutgoingMessages::class)->create($this->ticket, null, 'Ainda está por aí?', MessageOrigin::BOT, autoReply: true);
        Message::query()->whereKey($warning->id)->update(['created_at' => now()->subHours(2), 'delivery_status' => DeliveryStatus::QUEUED->value]);

        app(SendTicketMessage::class)->deliver($warning->refresh());

        Http::assertNothingSent();
        $fresh = $warning->fresh();
        $this->assertSame(DeliveryStatus::FAILED, $fresh?->delivery_status);
        $this->assertSame(SendFailure::CANCELLED, $fresh->failure_code);
        $this->assertSame('none', SendFailure::resend($fresh->failure_code));
    }

    public function test_mensagem_de_atendente_parada_na_fila_sai_mesmo_com_o_chamado_encerrado_depois(): void
    {
        Http::fake(['*/api/sendText' => Http::response(['id' => self::SENT_ID], 201)]);
        $this->ticket->update(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);
        $message = app(OutgoingMessages::class)->create($this->ticket, $this->author, 'Segue o orcamento');
        Message::query()->whereKey($message->id)->update(['created_at' => now()->subHours(2), 'delivery_status' => DeliveryStatus::QUEUED->value]);

        app(SendTicketMessage::class)->deliver($message->refresh());

        $this->assertSame(DeliveryStatus::SENT, $message->fresh()?->delivery_status);
    }

    public function test_aviso_criado_no_mesmo_instante_do_encerramento_sai(): void
    {
        Http::fake(['*/api/sendText' => Http::response(['id' => self::SENT_ID], 201)]);
        $closedAt = now()->subMinute()->startOfSecond();
        $this->ticket->update(['status' => TicketStatus::ENCERRADO, 'closed_at' => $closedAt]);
        $warning = app(OutgoingMessages::class)->create($this->ticket, null, 'Encerramos o atendimento.', MessageOrigin::BOT, autoReply: true);
        Message::query()->whereKey($warning->id)->update(['created_at' => $closedAt]);

        app(SendTicketMessage::class)->deliver($warning->refresh());

        $this->assertSame(DeliveryStatus::SENT, $warning->fresh()?->delivery_status);
    }

    public function test_a_linha_entra_na_janela_do_eco_antes_da_chamada_ao_waha(): void
    {
        $message = app(OutgoingMessages::class)->create($this->ticket, $this->author, 'Segue o orcamento');
        $this->travel(5)->minutes();
        $touchedAt = null;
        Http::fake(function ($request) use ($message, &$touchedAt) {
            $touchedAt ??= Message::query()->whereKey($message->id)->value('updated_at');

            return Http::response(['id' => self::SENT_ID], 201);
        });

        app(SendTicketMessage::class)->deliver($message);

        $this->assertEqualsWithDelta(now()->timestamp, strtotime((string) $touchedAt), 2);
    }

    public function test_job_que_morre_antes_do_envio_marca_a_mensagem_como_falha(): void
    {
        $message = app(OutgoingMessages::class)->create($this->ticket, $this->author, 'oi');

        (new SendTicketMessageJob($message->id))->failed(new RuntimeException('worker morto'));

        // Pode ter saído antes de o worker morrer: falha "sem resposta", que pede conferir no celular antes de reenviar.
        $fresh = $message->fresh();
        $this->assertSame(DeliveryStatus::FAILED, $fresh?->delivery_status);
        $this->assertSame('unknown', $fresh->failure_code);
        $this->assertStringContainsString('pode ter sido enviada', (string) $fresh->failure_reason);
    }

    public function test_job_que_falha_nao_sobrescreve_mensagem_ja_enviada(): void
    {
        $message = app(OutgoingMessages::class)->create($this->ticket, $this->author, 'oi');
        $message->update(['wa_message_id' => 'ABC', 'delivery_status' => DeliveryStatus::SENT]);

        (new SendTicketMessageJob($message->id))->failed(new RuntimeException('tarde demais'));

        $this->assertSame(DeliveryStatus::SENT, $message->fresh()?->delivery_status);
    }

    public function test_job_entrega_a_mensagem_gravada_pelo_handle(): void
    {
        Http::fake(['*/api/sendText' => Http::response(['id' => self::SENT_ID], 201)]);
        $message = app(OutgoingMessages::class)->create($this->ticket, $this->author, 'oi pela fila');

        app()->call([new SendTicketMessageJob($message->id), 'handle']);

        $this->assertSame(DeliveryStatus::SENT, $message->fresh()?->delivery_status);
        Http::assertSent(fn ($request) => $request['text'] === 'oi pela fila');
    }

    public function test_fila_de_saida_espera_mais_que_o_timeout_do_job(): void
    {
        $this->assertGreaterThan((new SendTicketMessageJob(1))->timeout, config()->integer('queue.connections.redis.retry_after'));
    }

    public function test_grava_a_linha_antes_de_chamar_o_waha(): void
    {
        $pendingWhenCalled = null;

        Http::fake(function () use (&$pendingWhenCalled) {
            $pendingWhenCalled = Message::query()->whereNull('wa_message_id')->whereNull('delivery_status')->where('origin', MessageOrigin::PAINEL->value)->count();

            return Http::response(['id' => self::SENT_ID], 201);
        });

        $this->send();

        $this->assertSame(1, $pendingWhenCalled);
    }

    public function test_preenche_o_wa_message_id_devolvido_e_registra_o_autor(): void
    {
        Http::fake(['*/api/sendText' => Http::response(['id' => self::SENT_ID], 201)]);

        $message = $this->send();

        $this->assertSame(WaMessageId::key(self::SENT_ID), $message->fresh()?->wa_message_id);
        $this->assertSame(MessageDirection::OUT, $message->direction);
        $this->assertSame(MessageOrigin::PAINEL, $message->origin);
        $this->assertSame($this->author->id, $message->author_user_id);
        $this->assertSame(DeliveryStatus::SENT, $message->fresh()?->delivery_status);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/sendText') && $request['chatId'] === self::PEER && $request['text'] === 'Segue o orcamento');
        $this->assertSame('message_out', $this->ticket->events()->latest('id')->value('type'));
        $this->assertNotNull($this->ticket->fresh()?->first_human_reply_at);
        $this->assertNotNull($this->ticket->fresh()?->last_outbound_at);
    }

    public function test_falha_do_waha_marca_failed_e_preserva_o_texto(): void
    {
        Http::fake(['*/api/sendText' => Http::response(['statusCode' => 500, 'exception' => ['message' => '2 UNKNOWN: recipient is not on WhatsApp']], 500)]);

        try {
            $this->send('texto importante');
            $this->fail('Deveria lançar WahaRequestException');
        } catch (WahaRequestException) {
            $message = Message::query()->sole();

            $this->assertSame(DeliveryStatus::FAILED, $message->delivery_status);
            $this->assertSame('texto importante', $message->body);
            $this->assertStringContainsString('recipient is not on WhatsApp', (string) $message->failure_reason);
            $this->assertNull($this->ticket->fresh()?->first_human_reply_at);
        }
    }

    public function test_ticket_desatualizado_nao_sobrescreve_first_human_reply_at(): void
    {
        $earlier = now()->subHour()->startOfSecond();
        Http::fake(function () use ($earlier) {
            Ticket::query()->whereKey($this->ticket->id)->update(['first_human_reply_at' => $earlier]);

            return Http::response(['id' => self::SENT_ID], 201);
        });

        $this->send();

        $this->assertSame($earlier->getTimestamp(), $this->ticket->fresh()?->first_human_reply_at?->getTimestamp());
    }

    /**
     * O eco `fromMe` chega pelo webhook antes de o WAHA responder ao envio.
     *
     * @param  array<string, string>  $response
     */
    private function fakeSendWithEcho(array $response, int $status): void
    {
        Http::fake(function ($request) use ($response, $status) {
            if (! str_ends_with($request->url(), '/api/sendText')) {
                return Http::response([], 201);
            }

            $echo = WahaEvent::create([
                'waha_event_id' => 'evt_echo',
                'channel_id' => $this->channel->id,
                'event' => 'message.any',
                'session' => 'main',
                'payload' => ['payload' => [
                    'id' => self::SENT_ID,
                    'from' => '5516999990001@c.us',
                    'to' => self::PEER,
                    'fromMe' => true,
                    'body' => 'Segue o orcamento',
                    'timestamp' => now()->timestamp,
                ]],
                'received_at' => now(),
            ]);
            app(IngestMessage::class)($echo);

            return Http::response($response, $status);
        });
    }

    public function test_eco_casado_antes_da_falha_http_nao_marca_a_mensagem_como_falha(): void
    {
        $this->fakeSendWithEcho(['message' => 'timeout'], 504);

        try {
            $this->send();
            $this->fail('Deveria relançar a falha do cliente');
        } catch (WahaRequestException) {
            $this->assertNotSame(DeliveryStatus::FAILED, Message::query()->sole()->delivery_status);
        }
    }

    public function test_eco_chegando_antes_da_resposta_do_waha_nao_duplica(): void
    {
        $this->fakeSendWithEcho(['id' => self::SENT_ID], 201);

        $message = $this->send();

        $this->assertSame(1, Message::query()->count());
        $this->assertSame(WaMessageId::key(self::SENT_ID), $message->fresh()?->wa_message_id);
        $this->assertSame(MessageOrigin::PAINEL, $message->fresh()?->origin);
    }

    public function test_eco_de_anexo_que_demorou_a_subir_e_adotado_pela_linha_do_painel(): void
    {
        // Presença (até 6 s) + upload (até 90 s): o eco chega bem depois do começo do envio e ainda é a mesma mensagem.
        $channel = $this->channel;
        $pending = Message::factory()->create([
            'ticket_id' => $this->ticket->id, 'channel_id' => $channel->id, 'contact_id' => $this->ticket->contact_id,
            'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'type' => 'text',
            'body' => 'segue o catálogo', 'wa_message_id' => null, 'delivery_status' => null,
        ]);
        Message::query()->whereKey($pending->id)->update(['updated_at' => now()->subSeconds(95)]);

        app(IngestMessage::class)(WahaEvent::create([
            'waha_event_id' => 'evt_eco_lento', 'channel_id' => $channel->id, 'event' => 'message.any', 'session' => 'main', 'received_at' => now(),
            'payload' => ['event' => 'message.any', 'session' => 'main', 'payload' => [
                'id' => 'true_5516997524950@c.us_LENTO', 'from' => '5516999990001@c.us', 'to' => '5516997524950@c.us', 'fromMe' => true,
                'body' => 'segue o catálogo', 'timestamp' => now()->timestamp, 'hasMedia' => false, 'source' => 'api',
            ]],
        ]));

        $this->assertSame(1, Message::query()->count(), 'o eco não vira uma segunda bolha "pelo celular"');
        $this->assertSame('LENTO', $pending->refresh()->wa_message_id);
    }
}
