<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\ReopenTicket;
use App\Enums\ClosedReason;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\TicketUpdated;
use App\Models\BusinessHour;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\InboundTicket;
use App\Services\Inbox\IncomingMessage;
use App\Services\Inbox\IngestMode;
use App\Services\Inbox\SlaClock;
use App\Settings\AutoCloseSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_slice;
use function str_contains;

class ReopenTicketTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Sector $vendas;

    private Contact $contact;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        // Sexta-feira 30/10/2026, 10h em São Paulo, dentro do expediente.
        $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00:00', 'America/Sao_Paulo')->utc()->startOfSecond());

        foreach ([1, 2, 3, 4, 5] as $weekday) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '12:00']);
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '13:00', 'closes_at' => '18:00']);
        }

        $this->channel = Channel::factory()->create();
        $this->vendas = Sector::factory()->create();
        $this->contact = Contact::factory()->create();
        $this->owner = $this->agent();
    }

    private function agent(UserRole $role = UserRole::ATENDENTE, bool $inSector = true): User
    {
        $user = User::factory()->create(['role' => $role]);

        if ($inSector) {
            $user->sectors()->attach($this->vendas->id);
        }

        return $user;
    }

    /** @param  array<string, mixed>  $attributes */
    private function closed(array $attributes = []): Ticket
    {
        return Ticket::factory()->create($attributes + [
            'contact_id' => $this->contact->id,
            'channel_id' => $this->channel->id,
            'status' => TicketStatus::ENCERRADO,
            'sector_id' => $this->vendas->id,
            'assigned_user_id' => $this->owner->id,
            'closed_at' => now()->subHour(),
            'closed_reason' => ClosedReason::MANUAL,
            'close_summary' => 'resolvido',
            'opened_at' => now()->subDay(),
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function sibling(TicketStatus $status, array $attributes = [], ?Channel $channel = null): Ticket
    {
        return Ticket::factory()->create($attributes + [
            'contact_id' => $this->contact->id,
            'channel_id' => ($channel ?? $this->channel)->id,
            'status' => $status,
        ]);
    }

    /** @return array<string, mixed> */
    private function state(Ticket $ticket): array
    {
        return $ticket->fresh()?->getAttributes() ?? [];
    }

    /** @return array<string, array{UserRole, bool}> */
    public static function quemReabre(): array
    {
        return [
            'atendente do setor' => [UserRole::ATENDENTE, true],
            'supervisor de fora do setor' => [UserRole::SUPERVISOR, false],
            'admin de fora do setor' => [UserRole::ADMIN, false],
        ];
    }

    #[DataProvider('quemReabre')]
    public function test_reabre_dentro_da_janela_com_quem_reabriu_como_responsavel_e_grava_o_evento(UserRole $role, bool $inSector): void
    {
        Event::fake([TicketUpdated::class]);
        $ticket = $this->closed(['auto_close_warned_at' => now()->subHours(2)]);
        $closedAt = $ticket->closed_at?->utc()->toIso8601String();
        $by = $this->agent($role, $inSector);

        $this->assertTrue((new ReopenTicket)($ticket, $by));

        $ticket->refresh();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
        $this->assertSame($by->id, $ticket->assigned_user_id);
        $this->assertSame($this->vendas->id, $ticket->sector_id);
        $this->assertNull($ticket->closed_at);
        $this->assertNull($ticket->closed_reason);
        $this->assertNull($ticket->close_reason_id);
        $this->assertNull($ticket->close_summary);
        $this->assertNull($ticket->auto_close_warned_at);
        $this->assertTrue(now()->equalTo($ticket->reopened_at));

        $event = $ticket->events()->where('type', 'reopened')->sole();
        $this->assertSame($by->id, $event->actor_user_id);
        $this->assertSame(['previous' => [
            'closed_at' => $closedAt,
            'closed_reason' => 'manual',
            'close_reason_id' => null,
            'close_summary' => 'resolvido',
            'assigned_user_id' => $this->owner->id,
        ]], $event->payload);
        Event::assertDispatched(TicketUpdated::class);
    }

    public function test_reabre_trava_a_abertura_do_par_e_o_setor_antes_de_reabrir(): void
    {
        $ticket = $this->closed();
        $locks = [];
        DB::listen(function ($query) use (&$locks): void {
            if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
                $locks[] = $query->bindings[0];
            }
            if (str_contains($query->sql, 'from "sectors"') && str_contains($query->sql, 'for share')) {
                $locks[] = 'setor';
            }
        });

        $this->assertTrue((new ReopenTicket)($ticket, $this->owner));

        $this->assertSame(['ticket:'.$this->contact->id.':'.$this->channel->id, 'setor'], array_slice($locks, 0, 2));
    }

    public function test_ticket_encerrado_sem_motivo_registrado_reabre_com_motivo_nulo_no_evento(): void
    {
        $ticket = $this->closed(['closed_reason' => null]);

        $this->assertTrue((new ReopenTicket)($ticket, $this->owner));

        $this->assertNull($ticket->events()->where('type', 'reopened')->sole()->payload['previous']['closed_reason']);
    }

    /** @return array<string, array{string}> */
    public static function recusas(): array
    {
        return [
            'fora da janela' => ['fora_da_janela'],
            'janela 0' => ['janela_zero'],
            'ticket mais novo aberto' => ['mais_novo_aberto'],
            'ticket mais novo encerrado' => ['mais_novo_encerrado'],
            'outro aberto do par' => ['outro_aberto'],
            'importado' => ['importado'],
            'mesclado' => ['mesclado'],
            'setor apagado' => ['setor_apagado'],
            'setor que deixou de receber' => ['setor_sem_receber'],
            'atendente de outro setor' => ['outro_setor'],
            'usuario inativo' => ['inativo'],
            'ja reaberto (segundo clique)' => ['ja_reaberto'],
        ];
    }

    #[DataProvider('recusas')]
    public function test_recusa_sem_mudar_o_ticket_nem_gravar_evento(string $cenario): void
    {
        $by = $this->owner;
        $ticket = $this->closed($cenario === 'importado' ? ['closed_reason' => ClosedReason::IMPORTADO] : ($cenario === 'mesclado' ? ['closed_reason' => ClosedReason::MESCLADO] : ($cenario === 'fora_da_janela' ? ['closed_at' => now()->subHours(25)] : [])));

        match ($cenario) {
            'janela_zero' => AutoCloseSettings::save(['reopen_hours' => 0]),
            'mais_novo_aberto' => $this->sibling(TicketStatus::AGUARDANDO),
            'mais_novo_encerrado' => $this->sibling(TicketStatus::ENCERRADO, ['closed_reason' => ClosedReason::MANUAL, 'closed_at' => now()->subMinutes(30)]),
            'outro_aberto' => $this->sibling(TicketStatus::EM_ATENDIMENTO),
            'setor_apagado' => $this->vendas->delete(),
            'setor_sem_receber' => $this->vendas->update(['status' => SectorStatus::DESATIVADO]),
            'outro_setor' => $by = $this->agent(UserRole::ATENDENTE, false),
            'inativo' => $this->owner->update(['active' => false]),
            'ja_reaberto' => $this->assertTrue((new ReopenTicket)($ticket, $this->owner)),
            default => null,
        };
        $state = $this->state($ticket);
        $events = $ticket->events()->count();

        $this->assertFalse((new ReopenTicket)($ticket, $by));

        $this->assertSame($state, $this->state($ticket));
        $this->assertSame($events, $ticket->events()->count());
    }

    public function test_ticket_mais_novo_importado_e_ticket_de_outro_canal_nao_bloqueiam(): void
    {
        $ticket = $this->closed();
        $this->sibling(TicketStatus::ENCERRADO, ['closed_reason' => ClosedReason::IMPORTADO, 'closed_at' => now()->subMinutes(30)]);
        $this->sibling(TicketStatus::AGUARDANDO, [], Channel::factory()->create(['waha_session' => 'outro']));

        $this->assertTrue((new ReopenTicket)($ticket, $this->owner));
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->fresh()?->status);
    }

    public function test_ticket_sem_setor_reabre_por_atendente_ativo(): void
    {
        $ticket = $this->closed(['sector_id' => null]);
        $any = $this->agent(UserRole::ATENDENTE, false);

        $this->assertTrue((new ReopenTicket)($ticket, $any));
        $this->assertSame($any->id, $ticket->fresh()?->assigned_user_id);
    }

    public function test_cliente_sem_resposta_recomeca_a_espera_do_sla_na_reabertura(): void
    {
        $ticket = $this->closed([
            'last_inbound_at' => now()->subHours(5),
            'last_outbound_at' => now()->subHours(6),
            'waiting_since' => now()->subHours(5),
            'sla_warn_at' => now()->subHours(4),
            'sla_due_at' => now()->subHours(3),
            'sla_warned_at' => now()->subHours(4),
            'sla_breached_at' => now()->subHours(3),
            'sla_alarm_muted_at' => now()->subHours(2),
        ]);

        $this->assertTrue((new ReopenTicket)($ticket, $this->owner));
        app(SlaClock::class)();

        $ticket->refresh();
        $this->assertTrue(now()->equalTo($ticket->waiting_since));
        $this->assertNotNull($ticket->sla_due_at);
        $this->assertTrue($ticket->sla_due_at->gt(now()));
        $this->assertNull($ticket->sla_breached_at);
        $this->assertNull($ticket->sla_alarm_muted_at);
        $this->assertSame(0, $ticket->events()->where('type', 'sla_breached')->count());
    }

    public function test_ultima_mensagem_nossa_reabre_sem_espera_nem_adocao_do_sla(): void
    {
        $ticket = $this->closed(['last_inbound_at' => now()->subHours(6), 'last_outbound_at' => now()->subHours(5)]);

        $this->assertTrue((new ReopenTicket)($ticket, $this->owner));
        app(SlaClock::class)();

        $ticket->refresh();
        $this->assertNull($ticket->waiting_since);
        $this->assertNull($ticket->sla_due_at);
    }

    public function test_mensagem_depois_da_reabertura_cai_no_ticket_reaberto_e_nao_abre_outro(): void
    {
        $ticket = $this->closed();
        $this->assertTrue((new ReopenTicket)($ticket, $this->owner));

        $incoming = new IncomingMessage('wamid-1', false, '5511999990000@c.us', 'chat', 'oi', CarbonImmutable::now(), null, null);
        $received = app(InboundTicket::class)->for($this->channel, $this->contact, $incoming, IngestMode::LIVE, now(), now());

        $this->assertSame($ticket->id, $received->id);
        $this->assertSame(1, Ticket::query()->where('contact_id', $this->contact->id)->count());
    }

    public function test_ticket_fechado_por_inatividade_e_reaberto_nao_fecha_de_novo_na_rodada(): void
    {
        AutoCloseSettings::save(['idle_minutes' => 60]);
        $ticket = $this->closed(['closed_reason' => ClosedReason::INATIVIDADE, 'last_outbound_at' => now()->subHours(3)]);
        Message::factory()->create(['ticket_id' => $ticket->id, 'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'sent_at' => now()->subHours(3)]);

        $this->assertTrue((new ReopenTicket)($ticket, $this->owner));
        $this->artisan('app:close-inactive-tickets')->assertSuccessful();

        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->fresh()?->status);
    }
}
