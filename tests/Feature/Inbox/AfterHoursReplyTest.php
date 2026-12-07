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
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\WahaEvent;
use App\Models\Workflow;
use App\Services\Inbox\AfterHoursReply;
use App\Services\Inbox\IngestMessage;
use App\Services\Inbox\SendTicketMessage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\TestCase;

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

    public function test_mensagem_ao_vivo_que_chegou_10_min_atrasada_recebe_a_resposta(): void
    {
        // Escrita com o número offline e reentregue agora pelo webhook: o cliente está esperando.
        $this->ingest($this->inbound('false_5516997524950@c.us_L1', ['timestamp' => now()->subMinutes(10)->timestamp]));

        $this->assertSame(1, $this->botMessages());
    }

    public function test_mensagem_ao_vivo_com_40_min_de_atraso_nao_recebe_resposta(): void
    {
        $this->ingest($this->inbound('false_5516997524950@c.us_L2', ['timestamp' => now()->subMinutes(40)->timestamp]));

        $this->assertSame(0, $this->botMessages());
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
        Setting::put('after_hours_enabled', false, 'boolean');

        $this->ingest($this->inbound());

        $this->assertSame(0, $this->botMessages());
    }

    private function incomingNow(): Message
    {
        $ticket = $this->openTicket(TicketStatus::EM_ATENDIMENTO, withWorkflow: true, humanAt: CarbonImmutable::now()->subDay());

        return Message::factory()->create([
            'ticket_id' => $ticket->id,
            'direction' => MessageDirection::IN,
            'origin' => MessageOrigin::CONTATO,
            'sent_at' => now(),
        ]);
    }

    /** @return list<string> SQL que tocou as tabelas de horário e de feriado */
    private function scheduleQueries(Message $incoming, ?Message &$reply = null): array
    {
        $sql = [];
        DB::listen(function ($query) use (&$sql): void {
            if (str_contains($query->sql, '"business_hours"') || str_contains($query->sql, '"holidays"')) {
                $sql[] = $query->sql;
            }
        });

        $reply = app(AfterHoursReply::class)($incoming);

        return $sql;
    }

    public function test_aviso_desligado_nao_consulta_o_horario(): void
    {
        Setting::put('after_hours_enabled', false, 'boolean');

        $sql = $this->scheduleQueries($this->incomingNow(), $reply);

        $this->assertNull($reply);
        $this->assertSame([], $sql);
    }

    public function test_aviso_le_faixas_e_feriados_uma_vez(): void
    {
        // Aviso de um fechamento anterior: o mesmo fechamento sairia cedo e o cálculo de horas úteis não rodaria.
        $incoming = $this->incomingNow();
        TicketEvent::query()->forceCreate(['ticket_id' => $incoming->ticket_id, 'type' => 'after_hours_reply', 'created_at' => now()->subDay()]);

        $sql = $this->scheduleQueries($incoming);

        $this->assertSame(1, $this->botMessages());
        $this->assertCount(1, array_filter($sql, fn (string $q) => str_contains($q, '"business_hours"')), implode(PHP_EOL, $sql));
        $this->assertCount(1, array_filter($sql, fn (string $q) => str_contains($q, '"holidays"')), implode(PHP_EOL, $sql));
    }

    public function test_texto_configurado_substitui_o_padrao(): void
    {
        Setting::put('after_hours_message', 'Fechados. Atendemos {{horario}}. Voltamos {{proximo_horario}}!');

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

    public function test_mesmo_fechamento_nao_repete(): void
    {
        $this->ingest($this->inbound());
        $this->at('2026-10-31 07:00');
        $this->ingest($this->inbound('false_5516997524950@c.us_A2'));

        $this->assertSame(1, $this->botMessages());
    }

    public function test_proximo_fechamento_avisa_de_novo(): void
    {
        $this->ingest($this->inbound());
        $this->at('2026-10-31 13:00');
        $this->ingest($this->inbound('false_5516997524950@c.us_A2'));

        $this->assertSame(2, $this->botMessages());
    }

    public function test_resposta_humana_ha_menos_de_5_min_segura_o_aviso(): void
    {
        $ticket = $this->openTicket(TicketStatus::EM_ATENDIMENTO);
        $this->outgoing($ticket, MessageOrigin::PAINEL, '2026-10-30 21:57');

        $this->ingest($this->inbound());

        $this->assertSame(0, $this->botMessages());
    }

    public function test_resposta_pelo_celular_ha_menos_de_5_min_segura_o_aviso(): void
    {
        $ticket = $this->openTicket(TicketStatus::EM_ATENDIMENTO);
        $this->outgoing($ticket, MessageOrigin::FORA_DO_PAINEL, '2026-10-30 21:58');

        $this->ingest($this->inbound());

        $this->assertSame(0, $this->botMessages());
    }

    public function test_resposta_humana_ha_mais_de_5_min_nao_segura(): void
    {
        $ticket = $this->openTicket(TicketStatus::EM_ATENDIMENTO);
        $this->outgoing($ticket, MessageOrigin::PAINEL, '2026-10-30 21:54');

        $this->ingest($this->inbound());

        $this->assertSame(1, $this->botMessages());
    }

    public function test_fluxo_que_ja_falou_neste_fechamento_segura_o_aviso(): void
    {
        $ticket = $this->openTicket(TicketStatus::AGUARDANDO);
        $this->outgoing($ticket, MessageOrigin::BOT, '2026-10-30 21:50');

        $this->ingest($this->inbound());

        $this->assertSame(1, $this->botMessages());
    }

    public function test_fluxo_que_falou_no_expediente_nao_segura(): void
    {
        $ticket = $this->openTicket(TicketStatus::AGUARDANDO);
        $this->outgoing($ticket, MessageOrigin::BOT, '2026-10-30 17:00');

        $this->ingest($this->inbound());

        $this->assertSame(2, $this->botMessages());
    }

    public function test_aviso_do_encerramento_automatico_nao_conta_como_avisado(): void
    {
        $ticket = $this->openTicket(TicketStatus::AGUARDANDO);
        $this->outgoing($ticket, MessageOrigin::BOT, '2026-10-30 21:00', autoReply: true);

        $this->ingest($this->inbound());

        $this->assertSame(2, $this->botMessages());
    }

    public function test_resposta_humana_que_falhou_no_envio_nao_segura_o_aviso(): void
    {
        $ticket = $this->openTicket(TicketStatus::EM_ATENDIMENTO);
        $this->outgoing($ticket, MessageOrigin::PAINEL, '2026-10-30 21:57');
        Message::query()->where('ticket_id', $ticket->id)->update(['delivery_status' => DeliveryStatus::FAILED->value]);

        $this->ingest($this->inbound());

        $this->assertSame(1, $this->botMessages());
    }

    public function test_aviso_gravado_segundos_depois_da_mensagem_do_cliente_conta_como_mesmo_fechamento(): void
    {
        $ticket = $this->openTicket(TicketStatus::AGUARDANDO);
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'after_hours_reply', 'created_at' => now()->addSeconds(10)]);

        $this->ingest($this->inbound());

        $this->assertSame(0, $this->botMessages());
    }

    public function test_fala_do_fluxo_gravada_segundos_depois_da_mensagem_do_cliente_conta_como_mesmo_fechamento(): void
    {
        $ticket = $this->openTicket(TicketStatus::AGUARDANDO);
        $this->outgoing($ticket, MessageOrigin::BOT, '2026-10-30 22:00:10');

        $this->ingest($this->inbound());

        $this->assertSame(1, $this->botMessages());
    }

    public function test_duas_mensagens_seguidas_em_atendimento_geram_um_aviso(): void
    {
        $this->openTicket(TicketStatus::EM_ATENDIMENTO, humanAt: CarbonImmutable::now()->subDay());

        $this->ingest($this->inbound());
        $this->ingest($this->inbound('false_5516997524950@c.us_A2'));

        $this->assertSame(1, $this->botMessages());
    }

    public function test_mensagem_antiga_do_historico_nao_dispara_resposta(): void
    {
        // Mais velha que a tolerância de 30 min das mensagens ao vivo: é histórico reprocessado, não cliente esperando.
        $this->ingest($this->inbound(extra: ['timestamp' => now()->subHour()->timestamp]));

        $this->assertSame(0, $this->botMessages());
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
