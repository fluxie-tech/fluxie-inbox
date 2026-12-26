<?php

namespace Tests\Feature\Inbox;

use App\Enums\DeliveryStatus;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Jobs\GoOfflineJob;
use App\Jobs\SendTicketMessageJob;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\InboundRow;
use App\Services\Inbox\IncomingMessage;
use App\Services\Inbox\LastInboundMark;
use App\Services\Inbox\OfflineSchedule;
use App\Services\Inbox\OutgoingMessages;
use App\Services\Inbox\Presence;
use App\Services\Inbox\SendTicketMessage;
use App\Services\Waha\WahaClient;
use App\Services\Waha\WahaRequestException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

use function count;
use function is_string;
use function preg_match;
use function preg_quote;
use function str_contains;
use function str_ends_with;
use function str_repeat;

class PresenceSendTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private Channel $channel;

    private Ticket $ticket;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Sleep::fake();

        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->ticket = Ticket::factory()
            ->for(Contact::factory()->create(['wa_id' => self::PEER]))
            ->for($this->channel)
            ->create(['status' => TicketStatus::EM_ATENDIMENTO]);
        $this->author = User::factory()->create();
        $this->ticket->update(['assigned_user_id' => $this->author->id]);
    }

    private function send(string $text = 'Segue o orcamento'): Message
    {
        $message = app(OutgoingMessages::class)->create($this->ticket, $this->author, $text);
        app(SendTicketMessage::class)->deliver($message);

        return $message;
    }

    public function test_sequencia_visto_digitando_envio(): void
    {
        Queue::fake();
        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN1']);
        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN2']);
        Http::fake(['*/api/sendText' => Http::response(['id' => 'true_x@c.us_OUT'], 201), '*' => Http::response([], 201)]);

        $this->send();

        Http::assertSentInOrder([
            fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && $r['presence'] === 'online',
            fn (Request $r) => str_ends_with($r->url(), '/api/sendSeen') && count($r['messageIds']) === 2
                && collect($r['messageIds'])->every(fn (string $id) => preg_match('/^false_'.preg_quote(self::PEER, '/').'_IN[12]$/', $id) === 1),
            fn (Request $r) => str_ends_with($r->url(), '/api/startTyping'),
            fn (Request $r) => str_ends_with($r->url(), '/api/stopTyping'),
            fn (Request $r) => str_ends_with($r->url(), '/api/sendText'),
        ]);
        Sleep::assertSleptTimes(1);
    }

    private function botSays(string $text): Message
    {
        $message = app(OutgoingMessages::class)->create($this->ticket, null, $text, MessageOrigin::BOT);
        app(SendTicketMessage::class)->deliver($message);

        return $message;
    }

    public function test_bot_manda_online_visto_e_digitando_antes_do_texto(): void
    {
        Queue::fake();
        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN1']);
        Http::fake(['*/api/sendText' => Http::response(['id' => 'true_x@c.us_OUT'], 201), '*' => Http::response([], 201)]);

        $this->botSays('Olá!');

        Http::assertSentInOrder([
            fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && $r['presence'] === 'online',
            fn (Request $r) => str_ends_with($r->url(), '/api/sendSeen'),
            fn (Request $r) => str_ends_with($r->url(), '/api/startTyping'),
            fn (Request $r) => str_ends_with($r->url(), '/api/stopTyping'),
            fn (Request $r) => str_ends_with($r->url(), '/api/sendText'),
        ]);
        Sleep::assertSleptTimes(1);
    }

    public function test_bot_em_lote_manda_visto_so_na_primeira(): void
    {
        Queue::fake();
        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN1']);
        Http::fake(['*/api/sendText' => Http::sequence()->push(['id' => 'true_x@c.us_1'], 201)->push(['id' => 'true_x@c.us_2'], 201), '*' => Http::response([], 201)]);

        $this->botSays('Olá!');
        $this->botSays('Escolha uma opção');

        $seen = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/sendSeen'));
        $typing = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/startTyping'));
        $this->assertCount(1, $seen);
        $this->assertCount(2, $typing, 'digitando vale para cada mensagem do lote');
    }

    public function test_resposta_do_cliente_ao_menu_ganha_visto_na_mesma_rodada_do_bot(): void
    {
        Queue::fake();
        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN1']);
        Http::fake(['*/api/sendText' => Http::sequence()->push(['id' => 'true_x@c.us_1'], 201)->push(['id' => 'true_x@c.us_2'], 201), '*' => Http::response([], 201)]);

        $this->botSays('Escolha uma opção');
        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN2']);
        $this->botSays('Certo');

        $seen = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/sendSeen'));
        $this->assertCount(2, $seen);
        $this->assertSame(['false_'.self::PEER.'_IN2'], $seen->last()[0]['messageIds']);
    }

    /** A mensagem do cliente pelo caminho real de ingestão (é ele que grava a marca `presence-last-in`). */
    private function clientSays(string $waId): Message
    {
        return app(InboundRow::class)->create($this->ticket, $this->ticket->contact()->firstOrFail(), new IncomingMessage(
            waId: $waId, fromMe: false, peer: self::PEER, type: 'text', body: 'oi', sentAt: CarbonImmutable::now(), alternateJid: null, pushName: null,
        ));
    }

    public function test_mensagem_nova_do_cliente_entre_duas_do_bot_recebe_visto(): void
    {
        Queue::fake();
        $this->clientSays('IN1');
        Http::fake(['*/api/sendText' => Http::sequence()->push(['id' => 'true_x@c.us_1'], 201)->push(['id' => 'true_x@c.us_2'], 201), '*' => Http::response([], 201)]);

        $this->botSays('Escolha uma opção');
        $this->clientSays('IN2');
        $this->botSays('Certo');

        $seen = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/sendSeen'));
        $this->assertCount(2, $seen);
        $this->assertSame(['false_'.self::PEER.'_IN2'], $seen->last()[0]['messageIds']);
    }

    public function test_marca_do_cliente_nao_volta_para_um_id_menor(): void
    {
        LastInboundMark::note($this->ticket->id, 6);
        LastInboundMark::note($this->ticket->id, 5);

        $this->assertSame(6, (int) Cache::get('presence-last-in:'.$this->ticket->id));
    }

    public function test_marca_que_nao_passa_do_visto_nao_consulta_o_banco_e_a_maior_consulta(): void
    {
        $message = Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN1', 'direction' => 'in']);
        LastInboundMark::note($this->ticket->id, $message->id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $already = LastInboundMark::newerThan($this->ticket->id, $message->id, 10);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $already);
        $this->assertSame([], $queries);
        $this->assertSame([$message->id], LastInboundMark::newerThan($this->ticket->id, $message->id - 1, 10)->modelKeys());
    }

    public function test_marca_do_cliente_so_grava_com_a_trava_do_ticket(): void
    {
        // Outro processo no meio do get/put: sem a trava, a gravação concorrente poderia rebaixar a marca.
        $held = Cache::lock('presence-last-in-lock:'.$this->ticket->id, 10);
        $this->assertTrue($held->get());

        LastInboundMark::note($this->ticket->id, 6);

        $this->assertNull(Cache::get('presence-last-in:'.$this->ticket->id));

        $held->release();
        LastInboundMark::note($this->ticket->id, 6);

        $this->assertSame(6, (int) Cache::get('presence-last-in:'.$this->ticket->id));
    }

    public function test_marca_que_falha_ao_gravar_e_esquecida(): void
    {
        LastInboundMark::note($this->ticket->id, 5);
        $held = Cache::lock('presence-last-in-lock:'.$this->ticket->id, 10);
        $this->assertTrue($held->get());

        LastInboundMark::note($this->ticket->id, 6);
        $held->release();

        $this->assertNull(Cache::get('presence-last-in:'.$this->ticket->id));
    }

    public function test_cache_fora_do_ar_nao_derruba_a_gravacao_da_mensagem_do_cliente(): void
    {
        Cache::shouldReceive('get')->andThrow(new RuntimeException('redis fora'));
        Cache::shouldReceive('put')->andThrow(new RuntimeException('redis fora'));

        $message = $this->clientSays('IN1');

        $this->assertTrue($message->exists);
    }

    public function test_mensagem_do_cliente_sem_id_do_whatsapp_nao_grava_marca(): void
    {
        $contact = $this->ticket->contact()->firstOrFail();
        app(InboundRow::class)->create($this->ticket, $contact, new IncomingMessage(
            waId: '', fromMe: false, peer: self::PEER, type: 'text', body: 'oi', sentAt: CarbonImmutable::now(), alternateJid: null, pushName: null,
        ));

        $this->assertNull(Cache::get('presence-last-in:'.$this->ticket->id));
    }

    public function test_falha_no_visto_do_bot_nao_impede_o_envio(): void
    {
        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN1']);
        Http::fake(['*/api/sendSeen' => Http::response('boom', 500), '*/api/sendText' => Http::response(['id' => 'true_x@c.us_OUT'], 201), '*' => Http::response([], 201)]);

        $message = $this->botSays('Olá!');

        $this->assertSame(DeliveryStatus::SENT, $message->fresh()?->delivery_status);
    }

    public function test_bot_nao_manda_typing_nem_paused_com_humano_ativo_na_conversa(): void
    {
        Queue::fake();
        Http::fake(['*/api/sendText' => Http::response(['id' => 'true_x@c.us_OUT'], 201), '*' => Http::response([], 201)]);
        app(Presence::class)->humanActive($this->channel, self::PEER);

        $this->botSays('Olá!');

        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/api/startTyping') || str_ends_with($r->url(), '/api/stopTyping'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/sendText'));
    }

    public function test_gravacao_do_atendente_pelo_livewire_segura_o_digitando_do_bot(): void
    {
        $this->withoutDefer(); // o aviso da gravação ao WAHA roda depois da resposta
        Queue::fake();
        Http::fake(['*/api/sendText' => Http::response(['id' => 'true_x@c.us_OUT'], 201), '*' => Http::response([], 201)]);

        Livewire::actingAs($this->author)->test(Inbox::class)->call('select', $this->ticket->id)->call('recording', true, $this->ticket->id);
        $this->botSays('Olá!');

        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/api/startTyping') || str_ends_with($r->url(), '/api/stopTyping'));
    }

    public function test_offline_pendente_do_bot_nao_derruba_a_gravacao_do_atendente(): void
    {
        Queue::fake();
        Http::fake(['*/api/sendText' => Http::response(['id' => 'true_x@c.us_OUT'], 201), '*' => Http::response([], 201)]);

        $this->botSays('Olá!');
        app(Presence::class)->humanActive($this->channel, self::PEER);

        $jobs = Queue::pushed(GoOfflineJob::class)->values();
        $this->assertCount(2, $jobs, 'o do bot e o que a gravação do atendente agendou');

        app()->call([$jobs[0], 'handle']);
        app()->call([$jobs[1], 'handle']);

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/presence') && $r['presence'] === 'offline');
        $this->assertCount(3, Queue::pushed(GoOfflineJob::class), 'com o humano ainda ativo, o offline é reagendado');
    }

    public function test_offline_sai_quando_nenhum_humano_esta_ativo(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response([], 201)]);
        app(Presence::class)->humanActive($this->channel, self::PEER);

        // Expira a marca "atendente ativo" como o TTL faria (o Redis do CI não obedece ao `travel`).
        Cache::forget('presence-human:'.$this->channel->id);
        app()->call([Queue::pushed(GoOfflineJob::class)->first(), 'handle']);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && $r['presence'] === 'offline');
    }

    public function test_envio_depois_de_digitar_de_verdade_nao_repete_a_espera_artificial(): void
    {
        Queue::fake();
        Http::fake(['*/api/sendText' => Http::response(['id' => 'true_x@c.us_OUT'], 201), '*' => Http::response([], 201)]);
        app(Presence::class)->humanActive($this->channel, self::PEER);

        $this->send();

        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/api/startTyping'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/stopTyping'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/sendText'));
        Sleep::assertNeverSlept();
    }

    public function test_visto_do_bot_tem_teto_de_3_segundos_e_o_do_atendente_o_padrao(): void
    {
        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN1']);
        $timeouts = [];
        $sent = 0;
        Http::fake(function (Request $request, array $options) use (&$timeouts, &$sent) {
            if (str_ends_with($request->url(), '/api/sendSeen')) {
                $timeouts[] = $options['timeout'] ?? null;
            }

            return Http::response(['id' => 'true_x@c.us_OUT'.(str_ends_with($request->url(), '/api/sendText') ? ++$sent : '')], 201);
        });

        $this->botSays('Olá!');
        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN2']); // o visto só sai para mensagem nova
        $this->send('Segue');

        $this->assertSame([3, 15], $timeouts);
    }

    public function test_bot_depois_do_bloco_esperar_nao_repete_o_digitando(): void
    {
        Queue::fake();
        Http::fake(['*/api/sendText' => Http::sequence()->push(['id' => 'true_x@c.us_1'], 201)->push(['id' => 'true_x@c.us_2'], 201), '*' => Http::response([], 201)]);
        app(Presence::class)->botTyped($this->ticket);

        $this->botSays('Pronto');

        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/api/startTyping'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/sendText'));
        Sleep::assertNeverSlept();

        $this->botSays('Outra');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/startTyping'));
    }

    public function test_online_sai_uma_vez_por_janela_e_de_novo_depois_do_offline(): void
    {
        Queue::fake();
        Http::fake(['*/api/sendText' => Http::sequence()->push(['id' => 'true_x@c.us_1'], 201)->push(['id' => 'true_x@c.us_2'], 201)->push(['id' => 'true_x@c.us_3'], 201), '*' => Http::response([], 201)]);
        $online = fn () => Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && ($r['presence'] ?? null) === 'online')->count();

        $this->botSays('Olá!');
        $this->botSays('Escolha uma opção');
        $this->assertSame(1, $online(), 'a rajada pede online uma vez só');

        app()->call([Queue::pushed(GoOfflineJob::class)->last(), 'handle']);
        $this->botSays('Outra');

        $this->assertSame(2, $online(), 'depois do offline a janela fecha e o online volta');
    }

    public function test_visto_nao_repete_ids_ja_vistos(): void
    {
        Queue::fake();
        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN1']);
        Http::fake(['*/api/sendText' => Http::sequence()->push(['id' => 'true_x@c.us_1'], 201)->push(['id' => 'true_x@c.us_2'], 201)->push(['id' => 'true_x@c.us_3'], 201), '*' => Http::response([], 201)]);
        $seen = fn () => Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/sendSeen'));

        $this->send('um');
        $this->send('dois');
        $this->assertCount(1, $seen(), 'a segunda resposta não reenvia o que já foi visto');

        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN2']);
        $this->send('tres');

        $this->assertCount(2, $seen());
        $this->assertSame(['false_'.self::PEER.'_IN2'], $seen()->last()[0]['messageIds']);
    }

    public function test_falha_no_digitando_nao_impede_o_envio(): void
    {
        Http::fake(['*/api/startTyping' => Http::response('boom', 500), '*/api/sendText' => Http::response(['id' => 'true_x@c.us_OUT'], 201), '*' => Http::response([], 201)]);

        $message = $this->send();

        $this->assertSame(DeliveryStatus::SENT, $message->fresh()?->delivery_status);
    }

    public function test_falha_no_visto_nao_impede_o_envio(): void
    {
        Message::factory()->for($this->ticket)->create(['wa_message_id' => 'IN1']);
        Http::fake(['*/api/sendSeen' => Http::response('boom', 500), '*/api/sendText' => Http::response(['id' => 'true_x@c.us_OUT'], 201), '*' => Http::response([], 201)]);

        $message = $this->send();

        $this->assertSame(DeliveryStatus::SENT, $message->fresh()?->delivery_status);
    }

    public function test_offline_so_dispara_do_ultimo_envio(): void
    {
        Queue::fake();
        Http::fake(['*/api/sendText' => Http::sequence()->push(['id' => 'true_x@c.us_1'], 201)->push(['id' => 'true_x@c.us_2'], 201), '*' => Http::response([], 201)]);

        $this->send('um');
        $this->send('dois');

        $jobs = Queue::pushed(GoOfflineJob::class)->values();
        $this->assertCount(2, $jobs);

        app()->call([$jobs[0], 'handle']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/presence') && $r['presence'] === 'offline');

        app()->call([$jobs[1], 'handle']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && $r['presence'] === 'offline');
    }

    public function test_erro_463_ou_475_marca_falha_com_motivo_proprio_e_nao_repete(): void
    {
        Log::spy();
        Http::fake(['*/api/sendText' => Http::response(['message' => '2 UNKNOWN: error 463 tc-token'], 500), '*' => Http::response([], 201)]);

        try {
            $this->send();
            $this->fail('Deveria relançar a falha do WAHA');
        } catch (WahaRequestException) {
            $message = Message::query()->sole();

            $this->assertSame(DeliveryStatus::FAILED, $message->delivery_status);
            $this->assertStringStartsWith('Limite do WhatsApp', (string) $message->failure_reason);
            Log::shouldHaveReceived('warning')->once();
            Http::assertSentCount(4);
            Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/restart') || (str_contains($r->url(), '/presence') && $r['presence'] !== 'online'));
        }
    }

    public function test_mensagem_a_sai_da_fila_antes_de_b(): void
    {
        Queue::fake();

        $screen = Livewire::actingAs($this->author)->test(Inbox::class)->call('select', $this->ticket->id);
        $screen->set('draft', 'a longa '.str_repeat('x', 300))->call('send');
        $screen->set('draft', 'b')->call('send');

        $ids = Queue::pushed(SendTicketMessageJob::class)->map(fn ($job) => $job->messageId)->values()->all();
        $this->assertSame(Message::query()->orderBy('id')->pluck('id')->all(), $ids);
        $this->assertSame('outbound', Queue::pushed(SendTicketMessageJob::class)->first()->queue);
    }

    public function test_token_do_offline_dura_mais_que_o_atraso(): void
    {
        $this->freezeTime();
        Queue::fake();
        Cache::spy();

        app(OfflineSchedule::class)->schedule($this->channel, 400);

        Cache::shouldHaveReceived('put')->withArgs(
            fn ($key, $value, $ttl): bool => $key === "presence-offline:{$this->channel->id}" && $ttl->getTimestamp() - now()->getTimestamp() >= 400 + 600,
        )->once();
    }

    public function test_offline_de_canal_apagado_termina_sem_erro(): void
    {
        (new GoOfflineJob(999999, 'x'))->handle(app(Presence::class));

        $this->addToAssertionCount(1);
    }

    public function test_sem_dizer_se_digita_a_presenca_mostra_o_digitando(): void
    {
        Http::fake(['*' => Http::response([], 201)]);
        $contact = $this->ticket->contact()->firstOrFail();

        app(Presence::class)->before(new WahaClient($this->channel), $this->ticket, $contact, 'oi');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/startTyping'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/stopTyping'));
    }

    public function test_o_digitando_do_bot_tem_teto_de_3_segundos_e_o_do_atendente_vai_ate_6(): void
    {
        Queue::fake();
        Http::fake(['*/api/sendText' => Http::sequence()->push(['id' => 'true_x@c.us_1'], 201)->push(['id' => 'true_x@c.us_2'], 201), '*' => Http::response([], 201)]);
        $longo = str_repeat('x', 500);

        $this->botSays($longo);
        $this->send($longo);

        Sleep::assertSequence([Sleep::for(3000)->milliseconds(), Sleep::for(6000)->milliseconds()]);
    }

    public function test_online_que_falha_registra_o_erro_e_e_pedido_de_novo_no_proximo_envio(): void
    {
        Queue::fake();
        Log::spy();
        Http::fake(['*/api/main/presence' => Http::sequence()->push('boom', 500)->push([], 201), '*/api/sendText' => Http::sequence()->push(['id' => 'true_x@c.us_1'], 201)->push(['id' => 'true_x@c.us_2'], 201), '*' => Http::response([], 201)]);

        $this->send('um');
        $this->send('dois');

        $online = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && ($r['presence'] ?? null) === 'online');
        $this->assertCount(2, $online);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message, 'online') && is_string($context['erro'] ?? null) && $context['erro'] !== '');
    }

    public function test_atendente_ativo_vale_so_para_o_canal_e_a_conversa_marcados(): void
    {
        Queue::fake();
        $presence = app(Presence::class);
        $other = Channel::factory()->connected()->create(['waha_session' => 'other']);

        $presence->humanActive($this->channel, self::PEER);

        $this->assertTrue($presence->isHumanActive($this->channel));
        $this->assertTrue($presence->isHumanActive($this->channel, self::PEER));
        $this->assertFalse($presence->isHumanActive($this->channel, '5511900000000@c.us'));
        $this->assertFalse($presence->isHumanActive($other));
        $this->assertFalse($presence->isHumanActive($other, self::PEER));
    }

    public function test_visto_sem_marca_guardada_cobre_ate_a_mensagem_de_id_1(): void
    {
        // A sequência sai do caminho do id 1, que o teste usa à mão (as linhas dos outros testes foram desfeitas).
        DB::statement("select setval(pg_get_serial_sequence('messages', 'id'), greatest(1000, (select coalesce(max(id), 0) from messages)))");
        Message::factory()->for($this->ticket)->create(['id' => 1, 'wa_message_id' => 'IN1', 'direction' => 'in']);
        Http::fake(['*/api/sendText' => Http::response(['id' => 'true_x@c.us_OUT'], 201), '*' => Http::response([], 201)]);

        $this->send();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/sendSeen') && $r['messageIds'] === ['false_'.self::PEER.'_IN1']);
    }
}
