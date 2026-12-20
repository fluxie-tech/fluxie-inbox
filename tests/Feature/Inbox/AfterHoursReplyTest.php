<?php

namespace Tests\Feature\Inbox;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Jobs\SendTicketMessageJob;
use App\Models\BusinessHour;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\WahaEvent;
use App\Models\Workflow;
use App\Services\Inbox\AfterHoursReply;
use App\Services\Inbox\IngestMessage;
use App\Services\Inbox\SendTicketMessage;
use App\Settings\SettingStore;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_merge;
use function range;
use function str_contains;
use function str_ends_with;
use function uniqid;

class AfterHoursReplyTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Queue::fake();
        Sleep::fake();

        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        foreach ([1, 2, 3, 4, 5] as $weekday) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '12:00']);
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '13:00', 'closes_at' => '18:00']);
        }

        BusinessHour::create(['weekday' => 6, 'opens_at' => '08:00', 'closes_at' => '12:00']);

        // Sexta-feira, 22h em São Paulo: fechado.
        $this->at('2026-10-30 22:00');
    }

    private function at(string $localTime): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($localTime, 'America/Sao_Paulo')->utc());
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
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
    private function inbound(string $id = 'false_5516997524950@c.us_A1', array $extra = []): array
    {
        return array_merge([
            'id' => $id,
            'from' => self::PEER,
            'fromMe' => false,
            'body' => 'Quero um orcamento',
            'timestamp' => now()->timestamp,
            'hasMedia' => false,
            '_data' => ['Info' => ['PushName' => 'Maria']],
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function ingest(array $payload): ?Message
    {
        return app(IngestMessage::class)($this->event($payload));
    }

    private function botMessages(): int
    {
        return Message::query()->where('origin', MessageOrigin::BOT->value)->count();
    }

    public function test_fora_do_horario_cria_uma_resposta_automatica_com_as_variaveis_preenchidas(): void
    {
        $this->ingest($this->inbound());

        $reply = Message::query()->where('origin', MessageOrigin::BOT->value)->sole();
        $this->assertSame(MessageDirection::OUT, $reply->direction);
        $this->assertNull($reply->author_user_id);
        $this->assertTrue($reply->auto_reply);
        $this->assertStringContainsString('de segunda a sexta, das 8h às 12h e das 13h às 18h; sábado, das 8h às 12h', $reply->body);
        $this->assertStringContainsString('Voltamos amanhã às 8h.', $reply->body);
        $this->assertStringNotContainsString('{{', $reply->body);
        Queue::assertPushed(SendTicketMessageJob::class, fn (SendTicketMessageJob $job) => $job->messageId === $reply->id);
        $this->assertSame(1, $reply->ticket->events()->where('type', 'after_hours_reply')->count());
    }

    /** @return array<string, array{int, int}> */
    public static function atrasosDaMensagemAoVivo(): array
    {
        return [
            '10 min: o cliente ainda espera' => [10, 1],
            '40 min: passou da tolerância de 30 min' => [40, 0],
            '1 h: histórico reprocessado, não cliente esperando' => [60, 0],
        ];
    }

    #[DataProvider('atrasosDaMensagemAoVivo')]
    public function test_mensagem_ao_vivo_so_recebe_a_resposta_dentro_da_tolerancia_de_atraso(int $minutosDeAtraso, int $respostas): void
    {
        // Escrita com o número offline e reentregue agora pelo webhook.
        $this->ingest($this->inbound('false_5516997524950@c.us_L1', ['timestamp' => now()->subMinutes($minutosDeAtraso)->timestamp]));

        $this->assertSame($respostas, $this->botMessages());
    }

    /** @return array<string, array{MessageDirection, MessageOrigin}> */
    public static function mensagensQueNaoSaoDoCliente(): array
    {
        return [
            'saída marcada como contato' => [MessageDirection::OUT, MessageOrigin::CONTATO],
            'entrada do robô' => [MessageDirection::IN, MessageOrigin::BOT],
            'entrada do painel' => [MessageDirection::IN, MessageOrigin::PAINEL],
        ];
    }

    #[DataProvider('mensagensQueNaoSaoDoCliente')]
    public function test_so_mensagem_recebida_do_cliente_dispara_o_aviso(MessageDirection $direction, MessageOrigin $origin): void
    {
        $ticket = $this->openTicket(TicketStatus::AGUARDANDO);
        $message = Message::factory()->create(['ticket_id' => $ticket->id, 'direction' => $direction, 'origin' => $origin, 'sent_at' => now()]);

        $this->assertNull(app(AfterHoursReply::class)($message));
        $this->assertSame(0, $ticket->events()->where('type', 'after_hours_reply')->count());
    }

    /** @return array<string, array{int, int}> */
    public static function idadeDaMensagem(): array
    {
        return ['300 s: ainda recente' => [300, 1], '301 s: já é histórico' => [301, 0]];
    }

    #[DataProvider('idadeDaMensagem')]
    public function test_limite_exato_de_cinco_minutos_para_mensagem_recente(int $segundos, int $respostas): void
    {
        $ticket = $this->openTicket(TicketStatus::AGUARDANDO);
        $message = Message::factory()->create(['ticket_id' => $ticket->id, 'direction' => MessageDirection::IN, 'origin' => MessageOrigin::CONTATO, 'sent_at' => now()->subSeconds($segundos)]);

        app(AfterHoursReply::class)($message);

        $this->assertSame($respostas, $this->botMessages());
    }

    public function test_modelo_so_com_espacos_usa_o_texto_padrao(): void
    {
        $reply = app(AfterHoursReply::class);

        $this->assertSame($reply->render(null, now()), $reply->render("  \n ", now()));
        $this->assertStringStartsWith('Olá! Recebemos sua mensagem.', $reply->render('   ', now()));
    }

    public function test_cinco_mensagens_seguidas_recebem_uma_unica_resposta(): void
    {
        foreach (range(1, 5) as $i) {
            $this->ingest($this->inbound("false_5516997524950@c.us_M{$i}"));
        }

        $this->assertSame(1, $this->botMessages());
    }

    public function test_dentro_do_horario_nao_responde(): void
    {
        $this->at('2026-10-30 10:00');

        $this->ingest($this->inbound());

        $this->assertSame(0, $this->botMessages());
    }

    public function test_resposta_desligada_nao_responde(): void
    {
        SettingStore::put('after_hours_enabled', false, 'boolean');

        $this->ingest($this->inbound());

        $this->assertSame(0, $this->botMessages());
    }

    public function test_texto_configurado_substitui_o_padrao(): void
    {
        SettingStore::put('after_hours_message', 'Fechados. Atendemos {{horario}}. Voltamos {{proximo_horario}}!');

        $this->ingest($this->inbound());

        $this->assertStringStartsWith('Fechados. Atendemos de segunda a sexta', Message::query()->where('origin', MessageOrigin::BOT->value)->sole()->body);
    }

    private function openTicket(TicketStatus $status, bool $withWorkflow = false, ?CarbonImmutable $humanAt = null): Ticket
    {
        if ($withWorkflow) {
            $this->channel->update(['workflow_id' => Workflow::factory()->create()->id]);
        }

        return Ticket::factory()->create([
            'contact_id' => Contact::factory()->create(['wa_id' => self::PEER]),
            'channel_id' => $this->channel->id,
            'status' => $status,
            'first_human_reply_at' => $humanAt,
        ]);
    }

    private function outgoing(Ticket $ticket, MessageOrigin $origin, string $localTime, bool $autoReply = false): void
    {
        Message::factory()->create([
            'ticket_id' => $ticket->id,
            'direction' => MessageDirection::OUT,
            'origin' => $origin,
            'auto_reply' => $autoReply,
            'sent_at' => CarbonImmutable::parse($localTime, 'America/Sao_Paulo')->utc(),
        ]);
    }

    public function test_conversa_em_atendimento_recebe_o_aviso_fora_do_horario(): void
    {
        $this->openTicket(TicketStatus::EM_ATENDIMENTO, withWorkflow: true, humanAt: CarbonImmutable::now()->subDay());

        $this->ingest($this->inbound());

        $this->assertSame(1, $this->botMessages());
    }

    public function test_conversa_aguardando_de_canal_com_automacao_recebe_o_aviso(): void
    {
        $this->openTicket(TicketStatus::AGUARDANDO, withWorkflow: true);

        $this->ingest($this->inbound());

        $this->assertSame(1, $this->botMessages());
    }

    public function test_ticket_na_automacao_nao_recebe_o_aviso(): void
    {
        $this->openTicket(TicketStatus::PENDENTE, withWorkflow: true);

        $this->ingest($this->inbound());

        $this->assertSame(0, $this->botMessages());
    }

    /** @return array<string, array{string, int}> */
    public static function segundasMensagens(): array
    {
        return ['mesmo fechamento (7h do dia seguinte)' => ['2026-10-31 07:00', 1], 'próximo fechamento (13h, almoço)' => ['2026-10-31 13:00', 2]];
    }

    #[DataProvider('segundasMensagens')]
    public function test_aviso_so_repete_no_proximo_fechamento(string $quando, int $respostas): void
    {
        $this->ingest($this->inbound());
        $this->at($quando);
        $this->ingest($this->inbound('false_5516997524950@c.us_A2'));

        $this->assertSame($respostas, $this->botMessages());
    }

    /** @return array<string, array{TicketStatus, MessageOrigin, string, bool, bool, int}> status, origem, hora local, auto_reply, falhou, mensagens do robô no fim */
    public static function mensagemAnterior(): array
    {
        $atendimento = TicketStatus::EM_ATENDIMENTO;
        $aguardando = TicketStatus::AGUARDANDO;

        return [
            'humana pelo painel há menos de 5 min segura' => [$atendimento, MessageOrigin::PAINEL, '2026-10-30 21:57', false, false, 0],
            'humana pelo celular há menos de 5 min segura' => [$atendimento, MessageOrigin::FORA_DO_PAINEL, '2026-10-30 21:58', false, false, 0],
            'humana há mais de 5 min não segura' => [$atendimento, MessageOrigin::PAINEL, '2026-10-30 21:54', false, false, 1],
            'humana que falhou no envio não segura' => [$atendimento, MessageOrigin::PAINEL, '2026-10-30 21:57', false, true, 1],
            'fluxo que já falou neste fechamento segura' => [$aguardando, MessageOrigin::BOT, '2026-10-30 21:50', false, false, 1],
            'fluxo que falou no expediente não segura' => [$aguardando, MessageOrigin::BOT, '2026-10-30 17:00', false, false, 2],
            'aviso do encerramento automático não conta como avisado' => [$aguardando, MessageOrigin::BOT, '2026-10-30 21:00', true, false, 2],
            'fala do fluxo segundos depois da mensagem do cliente é o mesmo fechamento' => [$aguardando, MessageOrigin::BOT, '2026-10-30 22:00:10', false, false, 1],
        ];
    }

    #[DataProvider('mensagemAnterior')]
    public function test_mensagem_anterior_da_equipe_ou_do_fluxo_decide_se_o_aviso_sai(TicketStatus $status, MessageOrigin $origin, string $quando, bool $autoReply, bool $falhou, int $mensagensDoRobo): void
    {
        $ticket = $this->openTicket($status);
        $this->outgoing($ticket, $origin, $quando, $autoReply);
        if ($falhou) {
            Message::query()->where('ticket_id', $ticket->id)->update(['delivery_status' => DeliveryStatus::FAILED->value]);
        }

        $this->ingest($this->inbound());

        $this->assertSame($mensagensDoRobo, $this->botMessages());
    }

    public function test_aviso_gravado_segundos_depois_da_mensagem_do_cliente_conta_como_mesmo_fechamento(): void
    {
        $ticket = $this->openTicket(TicketStatus::AGUARDANDO);
        $this->ticketEvent($ticket, 'after_hours_reply', now()->addSeconds(10));

        $this->ingest($this->inbound());

        $this->assertSame(0, $this->botMessages());
    }

    public function test_duas_mensagens_seguidas_em_atendimento_geram_um_aviso(): void
    {
        $this->openTicket(TicketStatus::EM_ATENDIMENTO, humanAt: CarbonImmutable::now()->subDay());

        $this->ingest($this->inbound());
        $this->ingest($this->inbound('false_5516997524950@c.us_A2'));

        $this->assertSame(1, $this->botMessages());
    }

    public function test_mensagem_enviada_pelo_celular_nao_dispara_resposta(): void
    {
        $this->ingest($this->inbound('true_5516997524950@c.us_F1', ['fromMe' => true, 'from' => '5516999990001@c.us', 'to' => self::PEER]));

        $this->assertSame(0, $this->botMessages());
    }

    public function test_resposta_automatica_nao_conta_como_resposta_humana_nem_adia_o_encerramento(): void
    {
        Http::fake(['*' => Http::response(['id' => 'true_5516997524950@c.us_BOT1'], 201)]);
        $this->ingest($this->inbound());
        $reply = Message::query()->where('origin', MessageOrigin::BOT->value)->sole();

        app(SendTicketMessage::class)->deliver($reply);

        // O robô fala no mesmo ritmo do atendente (visto e "digitando…"), mas isso não o torna uma resposta humana.
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'startTyping'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/sendText'));

        $ticket = $reply->ticket->fresh();
        $this->assertNull($ticket?->first_human_reply_at);
        $this->assertNull($ticket?->last_outbound_at);

        $this->at('2026-11-01 22:00');
        $this->artisan('app:close-inactive-tickets')->assertSuccessful();

        $this->assertSame(TicketStatus::AGUARDANDO, $ticket?->fresh()?->status);
    }

    public function test_eco_da_resposta_automatica_e_adotado_e_nao_vira_fora_do_painel(): void
    {
        $this->ingest($this->inbound());
        $reply = Message::query()->where('origin', MessageOrigin::BOT->value)->sole();
        $reply->touch();

        $this->ingest($this->inbound('true_5516997524950@c.us_ECHO1', [
            'fromMe' => true,
            'from' => '5516999990001@c.us',
            'to' => self::PEER,
            'body' => $reply->body,
        ]));

        $this->assertSame(0, Message::query()->where('origin', MessageOrigin::FORA_DO_PAINEL->value)->count());
        $this->assertSame('ECHO1', $reply->fresh()?->wa_message_id);
        $this->assertNull($reply->ticket->fresh()?->first_human_reply_at);
    }
}
