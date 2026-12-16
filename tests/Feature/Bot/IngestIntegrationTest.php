<?php

namespace Tests\Feature\Bot;

use App\Actions\Inbox\CloseTicket;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\TicketQueued;
use App\Events\TicketUpdated;
use App\Jobs\AdvanceBotSessionJob;
use App\Jobs\SendTicketMessageJob;
use App\Models\BotSession;
use App\Models\BusinessHour;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\WahaEvent;
use App\Models\WorkflowVersion;
use App\Services\Bot\BotEngine;
use App\Services\Bot\BotEntry;
use App\Services\Inbox\IngestMessage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class IngestIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private Channel $channel;

    private Sector $vendas;

    private Sector $suporte;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Queue::fake();
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->vendas = Sector::factory()->create(['name' => 'Vendas', 'menu_order' => 1]);
        $this->suporte = Sector::factory()->create(['name' => 'Suporte', 'menu_order' => 2]);
    }

    private function activate(): WorkflowVersion
    {
        $version = WorkflowVersion::factory()->create(['graph' => [
            'nodes' => [
                ['id' => 'i', 'type' => 'inicio', 'x' => 0, 'y' => 0, 'data' => []],
                ['id' => 'g', 'type' => 'mensagem', 'x' => 0, 'y' => 0, 'data' => ['texto' => 'Olá!']],
                ['id' => 'm', 'type' => 'menu_setores', 'x' => 0, 'y' => 0, 'data' => ['texto' => 'Escolha']],
                ['id' => 'f', 'type' => 'mensagem', 'x' => 0, 'y' => 0, 'data' => ['texto' => 'Protocolo {{protocolo}}']],
                ['id' => 't', 'type' => 'transferir', 'x' => 0, 'y' => 0, 'data' => []],
            ],
            'edges' => [
                ['from' => 'i', 'port' => 'out', 'to' => 'g'], ['from' => 'g', 'port' => 'out', 'to' => 'm'],
                ['from' => 'm', 'port' => 'setor', 'to' => 'f'], ['from' => 'f', 'port' => 'out', 'to' => 't'],
            ],
        ]]);
        $this->channel->update(['workflow_id' => $version->workflow_id]);

        return $version;
    }

    /** @param  array<string, mixed>  $extra */
    private function ingest(string $id, string $body = 'oi', array $extra = [], ?CarbonImmutable $receivedAt = null): ?Message
    {
        $mode = $extra['_mode'] ?? null;
        unset($extra['_mode']);
        $payload = array_merge(['id' => $id, 'from' => self::PEER, 'fromMe' => false, 'body' => $body, 'timestamp' => now()->timestamp, 'hasMedia' => false, '_data' => ['Info' => ['PushName' => 'Maria']]], $extra);

        $event = WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $this->channel->id,
            'event' => 'message',
            'session' => 'main',
            'payload' => ['event' => 'message', 'session' => 'main', 'payload' => $payload] + ($mode === null ? [] : ['mode' => $mode]),
            'received_at' => $receivedAt ?? now(),
        ]);

        return app(IngestMessage::class)($event);
    }

    /** Roda, na ordem, os jobs do bot que ficaram na fila falsa. */
    private function runBotJobs(): void
    {
        $jobs = Queue::pushed(AdvanceBotSessionJob::class)->all();
        Queue::fake();

        foreach ($jobs as $job) {
            app()->call([$job, 'handle']);
        }
    }

    private function ticket(): Ticket
    {
        return Ticket::query()->firstOrFail();
    }

    /** @return list<string> */
    private function botTexts(): array
    {
        return Message::query()->where('origin', MessageOrigin::BOT->value)->orderBy('id')->pluck('body')->all();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_canal_sem_workflow_continua_nascendo_aguardando(): void
    {
        $this->ingest('false_A1');

        $this->assertSame(TicketStatus::AGUARDANDO, $this->ticket()->status);
        $this->assertSame(0, BotSession::query()->count());
        Queue::assertNotPushed(AdvanceBotSessionJob::class);
    }

    public function test_canal_com_workflow_abre_pendente_e_so_entra_na_fila_ao_transferir(): void
    {
        Event::fake([TicketQueued::class]);
        User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $this->activate();

        $this->ingest('false_A1');

        $ticket = $this->ticket();
        $this->assertSame(TicketStatus::PENDENTE, $ticket->status);
        $this->assertNotNull($ticket->protocol);
        Event::assertNotDispatched(TicketQueued::class);
        Queue::assertPushed(AdvanceBotSessionJob::class, 1);

        $this->runBotJobs();
        $this->assertSame(['Olá!', "Escolha\n\n1 - Vendas\n2 - Suporte\n\nPara falar com um atendente digite #sair"], $this->botTexts());

        $this->travel(5)->seconds();
        $this->ingest('false_A2', '1', ['timestamp' => now()->timestamp]);
        $this->runBotJobs();

        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::AGUARDANDO, $fresh?->status);
        $this->assertSame($this->vendas->id, $fresh?->sector_id);
        $this->assertEqualsWithDelta(now()->timestamp, $fresh?->waiting_since?->timestamp, 5);
        Event::assertDispatched(TicketQueued::class);
    }

    /** Lock do ticket preso (job morto que não o soltou: até 120 s): a mensagem espera a vez em vez de ir para failed_jobs. */
    public function test_mensagem_espera_o_lock_do_ticket_preso_sem_se_perder(): void
    {
        $this->activate();
        $this->ingest('false_A1');
        $job = Queue::pushed(AdvanceBotSessionJob::class)->firstOrFail();

        $queue = Queue::getFacadeRoot()->queue;
        Queue::swap($queue);
        $queue->connection('database')->pushOn('bot', $job);
        $lock = Cache::lock('bot-ticket-'.$this->ticket()->id, 120);
        $lock->get();

        // As opções do worker da fila `bot` em docker/worker.sh; cada volta devolve o job à fila por 3 s.
        $work = fn () => $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'bot', '--once' => true, '--tries' => 6, '--sleep' => 0]);

        for ($i = 0; $i < 10; $i++) {
            $work();
            $this->travel(4)->seconds();
        }

        $lock->release();
        $work();

        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(['Olá!', "Escolha\n\n1 - Vendas\n2 - Suporte\n\nPara falar com um atendente digite #sair"], $this->botTexts());
    }

    /** Erro de verdade falha na terceira vez, mesmo com tentativas de sobra para o lock ocupado. */
    public function test_job_que_erra_tres_vezes_vai_para_failed_jobs(): void
    {
        $this->activate();
        $this->ingest('false_A1');
        $job = Queue::pushed(AdvanceBotSessionJob::class)->firstOrFail();
        $this->mock(BotEntry::class)->shouldReceive('advance')->andThrow(new \RuntimeException('falhou'));

        $queue = Queue::getFacadeRoot()->queue;
        Queue::swap($queue);
        $queue->connection('database')->pushOn('bot', $job);

        foreach (range(1, 3) as $ignored) {
            $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'bot', '--once' => true, '--tries' => 6, '--sleep' => 0]);
        }

        $this->assertSame(1, DB::table('failed_jobs')->count());
    }

    public function test_webhook_repetido_nao_reexecuta_o_bot(): void
    {
        $this->activate();

        $this->ingest('false_A1');
        $this->ingest('false_A1');

        Queue::assertPushed(AdvanceBotSessionJob::class, 1);
        $this->assertSame(1, Message::query()->where('origin', MessageOrigin::CONTATO->value)->count());
    }

    public function test_duas_mensagens_seguidas_geram_um_menu_so(): void
    {
        $this->activate();

        $this->ingest('false_A1', 'oi');
        $this->ingest('false_A2', 'oi');
        $this->travel(5)->seconds();
        $this->runBotJobs();

        $this->assertCount(2, $this->botTexts(), 'saudação + menu, sem aviso de opção inválida');
        $this->assertSame(0, BotSession::query()->firstOrFail()->attempts);
        $this->assertSame(TicketStatus::PENDENTE, $this->ticket()->status);
    }

    public function test_mensagem_antiga_reprocessada_nao_inicia_o_bot(): void
    {
        $this->activate();

        $this->ingest('false_OLD', 'oi', ['timestamp' => now()->subHour()->timestamp]);

        $this->assertSame(TicketStatus::AGUARDANDO, $this->ticket()->status);
        Queue::assertNotPushed(AdvanceBotSessionJob::class);
    }

    public function test_fila_inbound_atrasada_nao_derruba_o_bot(): void
    {
        $this->activate();
        $arrived = CarbonImmutable::now();

        // O webhook chegou agora, mas o job só roda 10 min depois (fila `inbound` represada).
        $this->travel(10)->minutes();
        $this->ingest('false_LATE', 'oi', ['timestamp' => $arrived->timestamp], $arrived);

        $this->assertSame(TicketStatus::PENDENTE, $this->ticket()->status);
        Queue::assertPushed(AdvanceBotSessionJob::class, 1);
    }

    public function test_mensagem_recuperada_antiga_continua_sem_bot(): void
    {
        $this->activate();

        $this->ingest('false_REC', 'oi', ['timestamp' => now()->subHour()->timestamp, '_mode' => 'recovered']);

        $this->assertSame(TicketStatus::AGUARDANDO, $this->ticket()->status);
        Queue::assertNotPushed(AdvanceBotSessionJob::class);
    }

    public function test_eco_lid_do_bot_chegando_durante_o_digitando_nao_chama_human_took_over(): void
    {
        $this->activate();
        $this->ingest('false_A1');
        $this->runBotJobs();

        $greeting = Message::query()->where('origin', MessageOrigin::BOT->value)->orderBy('id')->firstOrFail();
        $greeting->touch(); // o envio começou: o eco pode chegar antes da resposta do WAHA

        // O WhatsApp devolve o eco pelo chat `@lid` do cliente, com o telefone em `RecipientAlt`.
        $this->ingest('true_ECHOLID', $greeting->body, [
            'fromMe' => true,
            'from' => '5516999990001@c.us',
            'to' => '184226598404250@lid',
            '_data' => ['Info' => ['RecipientAlt' => '5516997524950@s.whatsapp.net']],
        ]);

        $this->assertSame(TicketStatus::PENDENTE, $this->ticket()->status);
        $this->assertSame(BotSession::ACTIVE, BotSession::query()->firstOrFail()->state);
        $this->assertSame(0, Message::query()->where('origin', MessageOrigin::FORA_DO_PAINEL->value)->count());
        $this->assertNull(TicketEvent::query()->where('type', 'bot_abandoned')->first());
        $this->assertSame('ECHOLID', $greeting->fresh()?->wa_message_id, 'o eco foi adotado pela linha do bot');
    }

    public function test_mensagem_do_celular_encerra_o_bot_e_o_ticket_segue_em_atendimento(): void
    {
        $this->activate();
        $this->ingest('false_A1');
        $this->runBotJobs();

        $this->ingest('true_H1', 'Já te atendo por aqui', ['fromMe' => true, 'from' => '5516999990001@c.us', 'to' => self::PEER]);

        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $this->ticket()->status);
        $this->assertSame(BotSession::ABANDONED, BotSession::query()->firstOrFail()->state);
        $this->assertNotNull(TicketEvent::query()->where('type', 'bot_abandoned')->first());
    }

    public function test_supervisor_que_encerra_o_ticket_pendente_fecha_a_sessao(): void
    {
        $this->activate();
        $this->ingest('false_A1');
        $this->runBotJobs();

        (new CloseTicket)($this->ticket(), User::factory()->create());

        $this->assertSame(BotSession::CLOSED, BotSession::query()->firstOrFail()->state);
    }

    public function test_resposta_automatica_de_fora_do_horario_nao_dispara_em_canal_com_workflow(): void
    {
        foreach ([1, 2, 3, 4, 5] as $weekday) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        }
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-30 22:00', 'America/Sao_Paulo'));
        $this->activate();

        $this->ingest('false_A1');
        $this->runBotJobs();

        $this->assertNull(TicketEvent::query()->where('type', 'after_hours_reply')->first());
        $this->assertSame('Olá!', $this->botTexts()[0]);
    }

    public function test_workflow_desativado_antes_do_job_libera_o_ticket_para_a_fila(): void
    {
        $this->activate();
        $this->ingest('false_A1');
        $this->channel->update(['workflow_id' => null]);

        $this->runBotJobs();

        $this->assertSame(TicketStatus::AGUARDANDO, $this->ticket()->status);
        $this->assertSame('sem_workflow', TicketEvent::query()->where('type', 'bot_handoff')->firstOrFail()->payload['reason']);
    }

    public function test_job_do_bot_ignora_ticket_que_saiu_da_triagem_e_mensagem_que_sumiu(): void
    {
        $this->activate();
        $ticket = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO]);
        $message = Message::factory()->create(['ticket_id' => $ticket->id]);

        app(BotEntry::class)->advance($ticket->id, $message->id);
        app(BotEntry::class)->advance($ticket->id, $message->id + 1000);

        $this->assertSame(0, BotSession::query()->count());
        $this->assertSame([], $this->botTexts());
    }

    public function test_celular_que_responde_ticket_fora_da_triagem_nao_mexe_em_nada(): void
    {
        $ticket = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO]);
        Event::fake([TicketUpdated::class]);

        app(BotEntry::class)->humanTookOver($ticket);

        $this->assertSame(TicketStatus::AGUARDANDO, $ticket->fresh()?->status);
        $this->assertNull(TicketEvent::query()->where('type', 'bot_abandoned')->first());
        Event::assertNotDispatched(TicketUpdated::class);
    }

    public function test_job_ignora_ticket_que_sumiu_e_mensagem_que_sumiu_com_ticket_pendente(): void
    {
        $this->activate();
        $ticket = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::PENDENTE]);
        $message = Message::factory()->create(['ticket_id' => $ticket->id]);

        app(BotEntry::class)->advance($ticket->id + 1000, $message->id);
        app(BotEntry::class)->advance($ticket->id, $message->id + 1000);

        $this->assertSame(0, BotSession::query()->count());
        $this->assertSame([], $this->botTexts());
        $this->assertSame(TicketStatus::PENDENTE, $ticket->fresh()?->status);
    }

    public function test_ticket_que_saiu_da_triagem_entre_a_leitura_e_o_inicio_nao_abre_sessao(): void
    {
        $this->activate();
        $ticket = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::PENDENTE]);
        $message = Message::factory()->create(['ticket_id' => $ticket->id]);
        // A leitura do canal fica entre a leitura do ticket e o início da sessão: é quando a fusão encerra o ticket.
        Channel::retrieved(fn () => Ticket::query()->whereKey($ticket->id)->update(['status' => TicketStatus::AGUARDANDO]));

        app(BotEntry::class)->advance($ticket->id, $message->id);

        $this->assertSame(0, BotSession::query()->count());
        $this->assertSame([], $this->botTexts());
        $this->assertSame(TicketStatus::AGUARDANDO, $ticket->fresh()?->status);
    }

    public function test_sessao_guarda_a_ultima_mensagem_tratada_e_nao_trata_a_mesma_duas_vezes(): void
    {
        $this->activate();
        $first = $this->ingest('false_A1');
        $this->runBotJobs();
        $session = BotSession::query()->firstOrFail();
        $this->assertSame($first?->id, $session->last_message_id);

        $this->travel(5)->seconds();
        $second = $this->ingest('false_A2', '9', ['timestamp' => now()->timestamp]);
        $this->runBotJobs();

        $this->assertSame($second?->id, $session->fresh()?->last_message_id);
        $this->assertSame(1, $session->fresh()?->attempts);
        $texts = $this->botTexts();

        foreach ([$second, $first] as $replayed) {
            app(BotEntry::class)->advance($this->ticket()->id, (int) $replayed?->id);
        }

        $this->assertSame(1, $session->fresh()?->attempts);
        $this->assertSame($texts, $this->botTexts());
        $this->assertSame($second?->id, $session->fresh()?->last_message_id);
    }

    public function test_primeira_resposta_a_sessao_sem_ultima_mensagem_conta_e_sessao_encerrada_nao(): void
    {
        $ticket = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::PENDENTE]);
        $session = app(BotEngine::class)->startIfPending($ticket, $this->activate());
        $this->assertNull($session?->fresh()?->last_message_id);
        $message = Message::factory()->create(['ticket_id' => $ticket->id, 'body' => '9', 'sent_at' => now()->addMinute()]);

        app(BotEntry::class)->advance($ticket->id, $message->id);

        $this->assertSame($message->id, $session?->fresh()?->last_message_id);
        $this->assertSame(1, $session?->fresh()?->attempts);

        $session?->update(['state' => BotSession::TRANSFERRED, 'last_message_id' => null]);
        app(BotEntry::class)->advance($ticket->id, $message->id);

        $this->assertNull($session?->fresh()?->last_message_id);
    }

    public function test_celular_que_responde_ticket_pendente_avisa_a_tela(): void
    {
        $ticket = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::PENDENTE]);
        Event::fake([TicketUpdated::class]);

        app(BotEntry::class)->humanTookOver($ticket);

        Event::assertDispatched(TicketUpdated::class, fn (TicketUpdated $event): bool => $event->ticketId === $ticket->id);
    }

    public function test_bot_entry_ignora_ticket_que_nao_esta_pendente(): void
    {
        $ticket = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO]);
        $message = Message::factory()->create(['ticket_id' => $ticket->id]);

        app(BotEntry::class)->handle($message);

        Queue::assertNotPushed(AdvanceBotSessionJob::class);
        $this->assertInstanceOf(BotEngine::class, app(BotEngine::class));
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }
}
