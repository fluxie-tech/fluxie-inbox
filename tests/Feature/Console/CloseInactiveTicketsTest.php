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
use Closure;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

use function count;
use function implode;
use function range;
use function str_contains;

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

    /** Troca o `CloseTicket`: roda `$before` ao fechar e falha no chamado `$failOn`. */
    private function replaceClose(int $failOn = 0, ?Closure $before = null): void
    {
        $this->app->instance(CloseTicket::class, new class($failOn, $before) extends CloseTicket
        {
            public function __construct(private readonly int $failOn, private readonly ?Closure $before) {}

            public function __invoke(Ticket $ticket, ?User $user, ClosedReason $reason = ClosedReason::MANUAL, ?CloseReason $closeReason = null, ?string $summary = null): bool
            {
                if ($this->before !== null) {
                    ($this->before)();
                }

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

    public function test_chamado_aberto_pelo_celular_sem_mensagem_do_cliente_tambem_encerra(): void
    {
        $ticket = $this->ticket(['last_inbound_at' => null]);
        $this->ours($ticket, 26 * 60);

        $this->artisan('app:close-inactive-tickets')->assertSuccessful();

        $this->assertSame(TicketStatus::ENCERRADO, $ticket->fresh()?->status);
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
        AutoCloseSettings::save(['warn_enabled' => true, 'idle_minutes' => 60]);
        foreach (range(1, 7) as $i) {
            $this->ours($this->ticket(), 61);
        }

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 5. Encerrados: 0.')->assertSuccessful();
        $this->assertSame(5, Message::query()->where('auto_reply', true)->count());
        Queue::assertPushed(SendTicketMessageJob::class, 5);

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 2. Encerrados: 0.')->assertSuccessful();
        $this->assertSame(7, Message::query()->where('auto_reply', true)->count());
        Queue::assertPushed(SendTicketMessageJob::class, 7);
    }

    public function test_limite_de_5_despedidas_por_rodada_deixa_o_resto_aberto_para_a_proxima(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['farewell_enabled' => true]);
        foreach (range(1, 7) as $i) {
            $this->ours($this->ticket(), 25 * 60);
        }

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 5.')->assertSuccessful();
        $this->assertSame(2, Ticket::query()->where('status', TicketStatus::EM_ATENDIMENTO->value)->count());
        Queue::assertPushed(SendTicketMessageJob::class, 5);

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 2.')->assertSuccessful();
        Queue::assertPushed(SendTicketMessageJob::class, 7);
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
    }

    public function test_aviso_nao_gasta_vaga_de_despedida_na_mesma_rodada(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'farewell_enabled' => true, 'idle_minutes' => 60, 'close_after_warn_minutes' => 30]);
        foreach (range(1, 5) as $i) {
            $this->ours($this->ticket(), 61);
        }
        foreach (range(1, 5) as $i) {
            $warned = $this->ticket();
            $this->ours($warned, 61);
            $warned->forceFill(['auto_close_warned_at' => now()->subMinutes(31)])->save();
        }

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 5. Encerrados: 5.')->assertSuccessful();

        Queue::assertPushed(SendTicketMessageJob::class, 10);
    }

    public function test_desligado_nao_olha_nenhum_chamado(): void
    {
        AutoCloseSettings::save(['enabled' => false]);
        $this->ours($this->ticket(), 25 * 60);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'from "tickets"')) {
                $queries[] = $query->sql;
            }
        });

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();

        $this->assertSame([], $queries);
    }

    public function test_o_travamento_do_chamado_vale_120_segundos(): void
    {
        config(['cache.default' => 'array']);
        $ticket = $this->ticket();
        $this->ours($ticket, 25 * 60);
        $busy = [];
        $probe = function () use ($ticket, &$busy): void {
            foreach ([119, 1] as $seconds) {
                $this->travel($seconds)->seconds();
                $other = Cache::lock('bot-ticket-'.$ticket->id, 1);
                $busy[] = ! $other->get();
                $other->release();
            }
        };
        $this->replaceClose(before: $probe);

        $this->artisan('app:close-inactive-tickets')->assertSuccessful();

        // Ocupado aos 119 s, livre aos 120 s.
        $this->assertSame([true, false], $busy);
    }

    public function test_erro_num_chamado_e_registrado_com_o_id_dele(): void
    {
        $handler = $this->app->make(ExceptionHandler::class);
        $this->assertInstanceOf(Handler::class, $handler);
        $seen = [];
        $handler->reportable(function (RuntimeException $e) use (&$seen): void {
            $seen[] = Context::get('auto_close_ticket_id');
        })->stop();
        $broken = $this->ticket();
        $this->ours($broken, 25 * 60);
        $this->replaceClose($broken->id);

        $this->artisan('app:close-inactive-tickets')->assertSuccessful();

        $this->assertSame([$broken->id], $seen);
    }

    public function test_falha_ao_criar_o_aviso_desfaz_a_marca_e_o_evento(): void
    {
        Exceptions::fake();
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'idle_minutes' => 60]);
        $ticket = $this->ticket();
        $this->ours($ticket, 61);
        $this->mock(OutgoingMessages::class)->shouldReceive('create')->andThrow(new RuntimeException('falhou ao criar'));

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();

        $this->assertNull($ticket->fresh()?->auto_close_warned_at);
        $this->assertSame(0, $ticket->events()->where('type', 'auto_close_warned')->count());
        $this->assertSame(0, $this->autoReplies($ticket));
        $this->assertNothingPushedExceptBroadcasts();
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'falhou ao criar');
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

    public function test_os_ajustes_sao_lidos_uma_vez_por_rodada(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'idle_minutes' => 60]);
        foreach (range(1, 5) as $i) {
            $this->ours($this->ticket(), 61 + $i);
        }

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'from "settings"')) {
                $queries[] = $query->sql;
            }
        });

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 5. Encerrados: 0.')->assertSuccessful();

        // Uma leitura por chave (8), não uma por chamado.
        $this->assertLessThanOrEqual(8, count($queries), implode('
', $queries));
    }

    public function test_chamado_cuja_ultima_e_do_cliente_nao_ocupa_vaga_dos_500_candidatos(): void
    {
        $now = now();
        $contacts = Contact::factory()->count(500)->create();
        Ticket::query()->insert($contacts->map(fn (Contact $contact): array => [
            'contact_id' => $contact->id, 'channel_id' => $this->channel->id, 'status' => TicketStatus::EM_ATENDIMENTO->value,
            'opened_at' => $now->subDays(5), 'created_at' => $now, 'updated_at' => $now,
        ])->all());
        Message::query()->insert(Ticket::query()->get(['id', 'contact_id'])->map(fn (Ticket $ticket): array => [
            'ticket_id' => $ticket->id, 'channel_id' => $this->channel->id, 'contact_id' => $ticket->contact_id, 'direction' => 'in', 'type' => 'text',
            'body' => 'oi', 'origin' => 'contato', 'sent_at' => $now->subDays(3), 'created_at' => $now, 'updated_at' => $now,
        ])->all());
        $due = $this->ticket();
        $this->ours($due, 25 * 60);

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 1.')->assertSuccessful();

        $this->assertSame(TicketStatus::ENCERRADO, $due->fresh()?->status);
    }

    public function test_rodar_de_novo_nao_duplica_aviso_nem_encerramento(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'farewell_enabled' => true, 'idle_minutes' => 60, 'close_after_warn_minutes' => 30]);
        $warned = $this->ticket();
        $closed = $this->ticket();
        $this->ours($warned, 61);
        $this->ours($closed, 61);
        $closed->forceFill(['auto_close_warned_at' => now()->subMinutes(31)])->save();
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 1. Encerrados: 1.')->assertSuccessful();

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();

        $this->assertSame(1, $this->autoReplies($warned));
        $this->assertSame(1, $this->autoReplies($closed));
        $this->assertSame(1, $closed->events()->where('type', 'closed')->count());
        Queue::assertPushed(SendTicketMessageJob::class, 2);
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

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'business_hours') || str_contains($query->sql, 'holidays')) {
                $queries[] = $query->sql;
            }
        });

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 5. Encerrados: 0.')->assertSuccessful();

        $this->assertLessThanOrEqual(2, count($queries), implode("\n", $queries));
    }

    public function test_marcado_com_aviso_ligado_nao_recebe_aviso_nem_evento(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'idle_minutes' => 60, 'close_after_warn_minutes' => 30]);
        $ticket = $this->ticket(['auto_close_paused_at' => now()]);
        $this->ours($ticket, 61);

        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();

        $this->assertNull($ticket->fresh()?->auto_close_warned_at);
        $this->assertSame(0, $ticket->events()->where('type', 'auto_close_warned')->count());
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_avisado_e_depois_marcado_continua_aberto_sem_despedida(): void
    {
        Queue::fake();
        AutoCloseSettings::save(['warn_enabled' => true, 'farewell_enabled' => true, 'idle_minutes' => 60, 'close_after_warn_minutes' => 30]);
        $ticket = $this->ticket();
        $this->ours($ticket, 61);
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 1. Encerrados: 0.')->assertSuccessful();

        $ticket->forceFill(['auto_close_paused_at' => now()])->save();
        $this->travel(40)->minutes();
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 0.')->assertSuccessful();

        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->fresh()?->status);
        $this->assertSame(1, $this->autoReplies($ticket));
    }

    public function test_desmarcar_devolve_o_ticket_ao_fluxo_normal(): void
    {
        $ticket = $this->ticket(['auto_close_paused_at' => now()]);
        $this->ours($ticket, 30 * 60);
        $this->artisan('app:close-inactive-tickets')->assertSuccessful();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->fresh()?->status);

        $ticket->forceFill(['auto_close_paused_at' => null])->save();
        $this->artisan('app:close-inactive-tickets')->expectsOutput('Avisos: 0. Encerrados: 1.')->assertSuccessful();

        $this->assertSame(TicketStatus::ENCERRADO, $ticket->fresh()?->status);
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
}
