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
use App\Services\Bot\BotEntry;
use App\Services\Inbox\AnnounceInbound;
use App\Services\Inbox\CallReplyEcho;
use App\Services\Inbox\InboundTicket;
use App\Services\Inbox\IncomingMessage;
use App\Services\Inbox\IngestMessage;
use App\Services\Inbox\IngestMode;
use App\Services\Inbox\StoreInbound;
use App\Settings\CallSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

use function array_filter;
use function array_merge;
use function str_contains;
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

        // No CI o cache é o Redis; a marca do cliente é conferida no cache em memória.
        config(['cache.default' => 'array']);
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
    private function inbound(string $id = 'false_5516997524950@c.us_ABC', array $extra = []): array
    {
        return array_merge([
            'id' => $id,
            'from' => self::PEER,
            'fromMe' => false,
            'body' => 'Quero um orcamento',
            'timestamp' => now()->timestamp,
            'hasMedia' => false,
            '_data' => ['Info' => ['PushName' => 'Maria Souza']],
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function fromPhone(string $id = 'true_5516997524950@c.us_ECO', array $extra = []): array
    {
        return array_merge([
            'id' => $id,
            'from' => '5516999990001@c.us',
            'to' => self::PEER,
            'fromMe' => true,
            'body' => 'Segue o orcamento',
            'timestamp' => now()->timestamp,
            'hasMedia' => false,
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function ingest(array $payload): ?Message
    {
        return app(IngestMessage::class)($this->event($payload));
    }

    private function incoming(string $waId = 'WAID1', bool $fromMe = false): IncomingMessage
    {
        return new IncomingMessage($waId, $fromMe, self::PEER, 'text', 'Oi', CarbonImmutable::now(), null, null);
    }

    public function test_o_evento_da_linha_do_tempo_guarda_o_id_da_mensagem(): void
    {
        $message = $this->ingest($this->inbound());
        $fromPhone = $this->ingest($this->fromPhone());

        $this->assertSame(['message_id' => $message?->id], TicketEvent::query()->where('type', 'message_in')->sole()->payload);
        $this->assertSame(['message_id' => $fromPhone?->id], TicketEvent::query()->where('type', 'message_out')->sole()->payload);
    }

    public function test_o_evento_de_mensagem_nova_nao_relê_o_ticket(): void
    {
        $ticket = Ticket::factory()->create(['channel_id' => $this->channel->id]);
        $message = Message::factory()->for($ticket)->create(['channel_id' => $this->channel->id]);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        app(AnnounceInbound::class)(Message::query()->findOrFail($message->id), $ticket, $this->incoming(fromMe: true), IngestMode::LIVE, now(), now());

        $this->assertSame([], array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from "tickets"')));
    }

    public function test_so_a_mensagem_do_cliente_deixa_a_marca_da_ultima_entrada_do_ticket(): void
    {
        $fromClient = $this->ingest($this->inbound());
        $ticket = Ticket::query()->sole();

        $this->assertSame($fromClient?->id, Cache::get("presence-last-in:{$ticket->id}"));

        Cache::forget("presence-last-in:{$ticket->id}");
        $this->ingest($this->fromPhone());

        $this->assertNull(Cache::get("presence-last-in:{$ticket->id}"));
    }

    public function test_mesma_mensagem_de_novo_nao_refaz_nada_do_que_a_primeira_vez_fez(): void
    {
        $first = $this->ingest($this->inbound());
        Queue::fake();

        $again = $this->ingest($this->inbound(extra: ['_data' => ['Info' => ['PushName' => 'Outro Nome']]]));

        $this->assertSame($first?->id, $again?->id);
        Queue::assertNothingPushed();
        $this->assertSame(1, Message::query()->count());
        $this->assertSame(1, TicketEvent::query()->where('type', 'message_in')->count());
    }

    public function test_o_eco_do_painel_adota_a_pendente_sem_tentar_gravar_outra_linha(): void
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
            'body' => 'Segue o orcamento',
        ]);

        $adopted = $this->ingest($this->fromPhone());

        $this->assertSame($pending->id, $adopted?->id);
        $this->assertSame('ECO', $pending->fresh()?->wa_message_id);
        // Uma tentativa de gravar a linha de novo falharia no índice único, mas gastaria um número da sequência de ids.
        $next = $this->ingest($this->inbound('false_5516997524950@c.us_NEXT'));
        $this->assertSame($pending->id + 1, $next?->id);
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

        $message = $this->ingest($this->inbound(extra: ['body' => 'Oi']));

        $this->assertNotSame($pending->id, $message?->id);
        $this->assertSame(MessageDirection::IN, $message?->direction);
        $this->assertNull($pending->fresh()?->wa_message_id);
    }

    public function test_ticket_em_triagem_do_bot_sai_das_maos_dele_na_resposta_pelo_celular_e_volta_atualizado(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PEER]);
        Ticket::factory()->create(['channel_id' => $this->channel->id, 'contact_id' => $contact->id, 'status' => TicketStatus::PENDENTE]);
        $incoming = new IncomingMessage('WAID9', true, self::PEER, 'text', 'Oi', CarbonImmutable::now(), null, null);

        $ticket = app(InboundTicket::class)->for($this->channel, $contact, $incoming, IngestMode::LIVE, now(), now());

        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
    }

    public function test_se_o_bot_larga_o_ticket_o_devolvido_reflete_o_banco(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PEER]);
        $ticket = Ticket::factory()->create(['channel_id' => $this->channel->id, 'contact_id' => $contact->id, 'status' => TicketStatus::PENDENTE]);
        // Outro processo já tinha mudado o ticket: o bot não faz nada, e o que volta tem que ser o que está gravado.
        $this->partialMock(BotEntry::class)
            ->shouldReceive('humanTookOver')
            ->andReturnUsing(fn (Ticket $held) => Ticket::query()->whereKey($held->id)->update(['status' => TicketStatus::ENCERRADO->value]));
        $incoming = new IncomingMessage('WAID8', true, self::PEER, 'text', 'Oi', CarbonImmutable::now(), null, null);

        $this->assertSame(TicketStatus::ENCERRADO, app(InboundTicket::class)->for($this->channel, $contact, $incoming, IngestMode::LIVE, now(), now())->status);
    }

    public function test_corrida_sem_a_linha_do_outro_job_devolve_o_erro_original(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PEER]);
        $this->mock(InboundTicket::class)
            ->shouldReceive('for')
            ->andThrow(new UniqueConstraintViolationException('pgsql', 'insert', [], new RuntimeException('duplicada')));

        $this->expectException(UniqueConstraintViolationException::class);

        app(StoreInbound::class)($this->channel, $contact, $this->incoming(), IngestMode::LIVE, now(), now());
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function ecosDeLigacao(): array
    {
        $eco = ['fromMe' => true, 'source' => 'api', 'hasMedia' => false];

        return [
            'eco da recusa' => [$eco, true],
            'eco sem a marca de mídia' => [['fromMe' => true, 'source' => 'api'], true],
            'do cliente' => [[...$eco, 'fromMe' => false], false],
            'sem a marca de quem enviou' => [['source' => 'api', 'hasMedia' => false], false],
            'com mídia' => [[...$eco, 'hasMedia' => true], false],
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    #[DataProvider('ecosDeLigacao')]
    public function test_so_o_eco_sem_midia_do_texto_de_recusa_e_eco_de_ligacao(array $extra, bool $expected): void
    {
        $event = $this->event([...['id' => 'true_5516997524950@c.us_'.uniqid(), 'from' => '5516999990001@c.us', 'to' => self::PEER, 'timestamp' => now()->timestamp], ...$extra, 'body' => CallSettings::message()]);

        $this->assertSame($expected, CallReplyEcho::matches($event));
    }
}
