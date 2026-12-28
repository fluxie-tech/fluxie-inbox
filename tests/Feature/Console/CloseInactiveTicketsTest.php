<?php

namespace Tests\Feature\Console;

use App\Actions\Inbox\CloseTicket;
use App\Actions\Inbox\PauseAutoClose;
use App\Enums\ClosedReason;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Jobs\SendTicketMessageJob;
use App\Models\BotSession;
use App\Models\BusinessHour;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AutoClose\AutoCloseClock;
use App\Services\AutoClose\AutoCloseDecision;
use App\Services\Inbox\OutgoingMessages;
use App\Settings\AutoCloseSettings;
use App\Settings\AutoCloseSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CloseInactiveTicketsTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        // Sexta-feira 27/11/2026, 15h UTC.
        $this->travelTo(CarbonImmutable::parse('2026-11-27 15:00:00', 'UTC'));
        $this->channel = Channel::factory()->connected()->create();
    }

    /** @param  array<string, mixed>  $attributes */
    private function ticket(array $attributes = []): Ticket
    {
        return Ticket::factory()->create($attributes + [
            'channel_id' => $this->channel->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => User::factory(),
            'opened_at' => now()->subDays(5),
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function message(Ticket $ticket, MessageDirection $direction, int $minutesAgo, array $attributes = []): Message
    {
        return Message::factory()->create([
            'ticket_id' => $ticket->id,
            'direction' => $direction,
            'origin' => $direction === MessageDirection::OUT ? MessageOrigin::PAINEL : MessageOrigin::CONTATO,
            'sent_at' => now()->subMinutes($minutesAgo),
            ...$attributes,
        ]);
    }

    private function ours(Ticket $ticket, int $minutesAgo): Message
    {
        return $this->message($ticket, MessageDirection::OUT, $minutesAgo);
    }

    private function autoReplies(Ticket $ticket): int
    {
        return $ticket->messages()->where('auto_reply', true)->count();
    }

    /** Troca o `CloseTicket`: falha no chamado `$failOn`. */
    private function replaceClose(int $failOn): void
    {
        $this->app->instance(CloseTicket::class, new class($failOn) extends CloseTicket
        {
            public function __construct(private readonly int $failOn) {}

            public function __invoke(Ticket $ticket, ?User $user, ClosedReason $reason = ClosedReason::MANUAL, ?CloseReason $closeReason = null, ?string $summary = null): bool
            {
                if ($ticket->id === $this->failOn) {
                    throw new RuntimeException('falhou neste chamado');
                }

                return parent::__invoke($ticket, $user, $reason, $closeReason, $summary);
            }
        });
    }

    public function test_esta_agendado_a_cada_minuto(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'app:close-inactive-tickets'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(10, $event->expiresAt);
    }

    public function test_padrao_encerra_parado_ha_24h_cuja_ultima_e_nossa_e_fecha_a_sessao_do_bot(): void
    {
        Queue::fake();
        $ticket = $this->ticket();
        $this->message($ticket, MessageDirection::IN, 30 * 60);
        $this->ours($ticket, 25 * 60);
        $session = BotSession::factory()->create(['ticket_id' => $ticket->id, 'state' => BotSession::ACTIVE, 'expires_at' => null]);

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 1.')->assertSuccessful();

        $ticket->refresh();
        $this->assertSame(TicketStatus::ENCERRADO, $ticket->status);
        $this->assertSame(ClosedReason::INATIVIDADE, $ticket->closed_reason);
        $this->assertNull($ticket->close_reason_id);
        $this->assertNull($ticket->close_summary);
        $this->assertSame(BotSession::CLOSED, $session->fresh()?->state);

        $event = $ticket->events()->where('type', 'closed')->sole();
        $this->assertNull($event->actor_user_id);
        $this->assertSame(['reason' => 'inatividade'], Arr::except($event->payload, 'before'));
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    /**
     * Nenhum destes chamados é avisado nem encerrado: cada caso para em uma condição diferente (o pré-filtro do comando
     * ou a decisão do relógio).
     *
     * @param  array<string, mixed>  $settings
     * @param  list<array{string, int}>  $messages  direção ('in' ou 'out') e minutos atrás, na ordem de criação
     */
    #[DataProvider('chamadosQueNaoMudam')]
    public function test_chamado_fora_das_condicoes_nao_recebe_aviso_nem_encerra(array $settings, TicketStatus $status, bool $paused, array $messages): void
    {
        Queue::fake();
        if ($settings !== []) {
            AutoCloseSettings::save($settings);
        }
        $ticket = $this->ticket([
            'status' => $status,
            'assigned_user_id' => $status === TicketStatus::EM_ATENDIMENTO ? User::factory() : null,
            'auto_close_paused_at' => $paused ? now() : null,
        ]);
        foreach ($messages as [$direction, $minutesAgo]) {
            $this->message($ticket, MessageDirection::from($direction), $minutesAgo);
        }

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();

        $this->assertSame($status, $ticket->fresh()?->status);
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    /** @return array<string, array{array<string, mixed>, TicketStatus, bool, list<array{string, int}>}> */
    public static function chamadosQueNaoMudam(): array
    {
        return [
            'antes de 24h' => [[], TicketStatus::EM_ATENDIMENTO, false, [['out', 23 * 60]]],
            'última mensagem é do cliente, por mais velha que seja' => [[], TicketStatus::EM_ATENDIMENTO, false, [['out', 4 * 24 * 60], ['in', 3 * 24 * 60]]],
            'desligado' => [['enabled' => false], TicketStatus::EM_ATENDIMENTO, false, [['out', 40 * 60]]],
            'aguardando na fila nunca recebe aviso nem fecha' => [['warn_enabled' => true, 'idle_minutes' => 60], TicketStatus::AGUARDANDO, false, [['out', 10 * 24 * 60]]],
            'marcado com aviso desligado' => [[], TicketStatus::EM_ATENDIMENTO, true, [['out', 30 * 60]]],
        ];
    }

    public function test_aviso_ligado_manda_o_aviso_marca_e_encerra_depois_de_y_com_despedida(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'farewell_enabled' => true, 'idle_minutes' => 60, 'close_after_warn_minutes' => 30]);
        $ticket = $this->ticket();
        $this->ours($ticket, 61);

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 1. Encerrados: 0.')->assertSuccessful();

        $ticket->refresh();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
        $this->assertNotNull($ticket->auto_close_warned_at);
        $this->assertSame(1, $this->autoReplies($ticket));
        Queue::assertPushed(SendTicketMessageJob::class, 1);
        $this->assertSame(1, $ticket->events()->where('type', 'auto_close_warned')->count());

        $this->travel(29)->minutes();
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->fresh()?->status);

        $this->travel(2)->minutes();
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 1.')->assertSuccessful();
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();

        $this->assertSame(TicketStatus::ENCERRADO, $ticket->fresh()?->status);
        $this->assertSame(2, $this->autoReplies($ticket));
        Queue::assertPushed(SendTicketMessageJob::class, 2);
        $this->assertSame(1, $ticket->events()->where('type', 'auto_close_warned')->count());
        $this->assertSame(['reason' => 'inatividade', 'farewell' => true], Arr::except($ticket->events()->where('type', 'closed')->sole()->payload, 'before'));
        $this->assertStringContainsString('Encerramos o atendimento', (string) $ticket->messages()->where('auto_reply', true)->latest('id')->value('body'));
    }

    public function test_cliente_responde_ao_aviso_e_nao_encerra(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'idle_minutes' => 60, 'close_after_warn_minutes' => 30]);
        $ticket = $this->ticket();
        $this->ours($ticket, 61);
        $this->artisan('app:close-inactive-tickets')->assertSuccessful();

        $this->travel(10)->minutes();
        $this->message($ticket, MessageDirection::IN, 0);
        $this->travel(30)->minutes();
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();

        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->fresh()?->status);
        $this->assertSame(1, $this->autoReplies($ticket));
    }

    public function test_canal_parado_nao_manda_nada_e_encerra_em_x(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'farewell_enabled' => true, 'idle_minutes' => 60]);
        $stopped = $this->ticket(['channel_id' => Channel::factory()->create(['waha_session' => 'parado'])->id]);
        $inactive = $this->ticket(['channel_id' => Channel::factory()->connected()->create(['waha_session' => 'inativo', 'active' => false])->id]);
        $this->ours($stopped, 61);
        $this->ours($inactive, 61);

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 2.')->assertSuccessful();

        $this->assertSame(TicketStatus::ENCERRADO, $stopped->fresh()?->status);
        $this->assertSame(TicketStatus::ENCERRADO, $inactive->fresh()?->status);
        $this->assertSame(0, Message::query()->where('auto_reply', true)->count());
        $this->assertSame(['reason' => 'inatividade'], Arr::except($stopped->events()->where('type', 'closed')->sole()->payload, 'before'));
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_limite_de_5_avisos_por_rodada(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'farewell_enabled' => true, 'idle_minutes' => 60, 'close_after_warn_minutes' => 30]);
        foreach (range(1, 7) as $i) {
            $this->ours($this->ticket(), 61);
        }
        // Os avisos não gastam a vaga de despedida destes dois.
        foreach (range(1, 2) as $i) {
            $this->ours($this->ticket(['auto_close_warned_at' => now()->subMinutes(31)]), 61);
        }

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 5. Encerrados: 2.')->assertSuccessful();
        Queue::assertPushed(SendTicketMessageJob::class, 7);

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 2. Encerrados: 0.')->assertSuccessful();
        Queue::assertPushed(SendTicketMessageJob::class, 9);
    }

    public function test_erro_num_chamado_nao_para_a_rodada_e_solta_o_travamento(): void
    {
        Exceptions::fake();
        $broken = $this->ticket();
        $healthy = $this->ticket();
        $this->ours($broken, 25 * 60);
        $this->ours($healthy, 25 * 60);
        $this->replaceClose($broken->id);

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 1.')->assertSuccessful();

        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $broken->fresh()?->status);
        $this->assertSame(TicketStatus::ENCERRADO, $healthy->fresh()?->status);
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'falhou neste chamado');
        $lock = Cache::lock('bot-ticket-'.$broken->id, 5);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_despedida_so_gasta_vaga_quando_sai_e_canal_parado_fecha_mesmo_com_o_limite_esgotado(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['farewell_enabled' => true]);
        $stopped = Channel::factory()->create(['waha_session' => 'parado'])->id;
        foreach ([$stopped, $stopped, $stopped, $stopped, $stopped, null, null, null, null, null, null, null, $stopped] as $channel) {
            $this->ours($this->ticket($channel === null ? [] : ['channel_id' => $channel]), 25 * 60);
        }

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 11.')->assertSuccessful();

        $this->assertSame(2, Ticket::query()->where('status', TicketStatus::EM_ATENDIMENTO->value)->count());
        Queue::assertPushed(SendTicketMessageJob::class, 5);

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 2.')->assertSuccessful();
        Queue::assertPushed(SendTicketMessageJob::class, 7);
    }

    public function test_falha_ao_criar_a_despedida_desfaz_o_encerramento(): void
    {
        Exceptions::fake();
        Queue::fake();
        AutoCloseSettings::save(['farewell_enabled' => true]);
        $ticket = $this->ticket();
        $this->ours($ticket, 25 * 60);
        $this->mock(OutgoingMessages::class)->shouldReceive('create')->andThrow(new RuntimeException('falhou ao criar'));

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();

        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->fresh()?->status);
        $this->assertSame(0, $ticket->events()->where('type', 'closed')->count());
        $this->assertSame(0, $this->autoReplies($ticket));
        $this->assertNothingPushedExceptBroadcasts();
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'falhou ao criar');
    }

    public function test_chamado_com_o_travamento_do_bot_ocupado_espera_a_proxima_rodada_e_nao_conta(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'idle_minutes' => 60]);
        $busy = $this->ticket();
        $free = $this->ticket();
        $this->ours($busy, 61);
        $this->ours($free, 61);
        $held = Cache::lock('bot-ticket-'.$busy->id, 120);
        $this->assertTrue($held->get());

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 1. Encerrados: 0.')->assertSuccessful();

        $this->assertNull($busy->fresh()?->auto_close_warned_at);
        $this->assertSame(0, $this->autoReplies($busy));
        $this->assertSame(1, $this->autoReplies($free));
        $held->release();

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 1. Encerrados: 0.')->assertSuccessful();
        $this->assertSame(1, $this->autoReplies($busy));
    }

    public function test_texto_do_aviso_preenche_nome_e_protocolo_e_sai_sem_assinatura(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'idle_minutes' => 60, 'warn_message' => 'Oi {{nome}}, o chamado {{protocolo}} segue aberto.']);
        $ticket = $this->ticket(['contact_id' => Contact::factory()->create(['name' => 'Maria Souza'])->id]);
        $this->ours($ticket, 61);

        $this->artisan('app:close-inactive-tickets')->assertSuccessful();

        $warning = $ticket->messages()->where('auto_reply', true)->sole();
        $this->assertSame('Oi Maria Souza, o chamado '.$ticket->protocol.' segue aberto.', $warning->body);
        $this->assertNull($warning->author_user_id);
        $this->assertSame(MessageOrigin::BOT, $warning->origin);
        $this->assertSame(MessageDirection::OUT, $warning->direction);
        Queue::assertPushed(SendTicketMessageJob::class, fn (SendTicketMessageJob $job): bool => $job->messageId === $warning->id);
    }

    public function test_o_horario_de_atendimento_e_lido_uma_vez_por_rodada(): void
    {
        Queue::fake();
        BusinessHour::create(['weekday' => 5, 'opens_at' => '00:00', 'closes_at' => '23:59']);
        AutoCloseSettings::save(['warn_enabled' => true, 'idle_minutes' => 60, 'business_hours_only' => true]);
        foreach (range(1, 5) as $i) {
            $this->ours($this->ticket(), 61 + $i);
        }

        $queries = 0;
        DB::listen(function ($query) use (&$queries): void {
            $queries += (int) (str_contains($query->sql, 'business_hours') || str_contains($query->sql, 'holidays'));
        });

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 5. Encerrados: 0.')->assertSuccessful();

        $this->assertLessThanOrEqual(2, $queries);
    }

    public function test_avisado_pausado_e_retomado_fecha_depois_de_y_desde_o_aviso(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'idle_minutes' => 60, 'close_after_warn_minutes' => 30]);
        $user = User::factory()->create();
        $ticket = $this->ticket();
        $this->ours($ticket, 61);
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 1. Encerrados: 0.')->assertSuccessful();

        (new PauseAutoClose)($ticket, $user, true);
        $this->travel(40)->minutes();
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();

        (new PauseAutoClose)($ticket, $user, false);
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 1.')->assertSuccessful();

        $ticket->refresh();
        $this->assertSame(TicketStatus::ENCERRADO, $ticket->status);
        $this->assertSame(ClosedReason::INATIVIDADE, $ticket->closed_reason);
    }

    /** O chamado sumiu entre a lista de candidatos e a trava da linha: a rodada não faz nada e não falha. */
    public function test_chamado_que_sumiu_antes_da_trava_nao_faz_nada(): void
    {
        $step = app(AutoCloseDecision::class)(
            999_999, new AutoCloseClock, new AutoCloseSnapshot(true, 60, false, '', 60, false, '', false), CarbonImmutable::now(), true, true,
        );

        $this->assertNull($step);
        $this->assertSame(0, Message::query()->count());
    }

    /** Prazo parado pelo expediente: o mesmo chamado volta a cada minuto, e travá-lo à toa era metade das consultas do banco. */
    public function test_candidato_que_ainda_nao_venceu_nao_trava_nem_abre_transacao(): void
    {
        BusinessHour::create(['weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '18:00']);
        AutoCloseSettings::save(['idle_minutes' => 60, 'business_hours_only' => true]);
        $this->ours($this->ticket(), 120);
        $locks = 0;
        DB::listen(function ($query) use (&$locks): void {
            $locks += (int) str_contains($query->sql, 'for update');
        });

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();
        $this->assertSame(0, $locks);

        // Segunda-feira, uma hora de expediente depois: vence, e só então trava.
        $this->travelTo(CarbonImmutable::parse('2026-11-30 14:00:00', 'UTC'));
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 1.')->assertSuccessful();
        $this->assertGreaterThan(0, $locks);
    }
}
