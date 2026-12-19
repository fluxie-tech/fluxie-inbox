<?php

namespace Tests\Feature\Models;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TicketScopesTest extends TestCase
{
    use RefreshDatabase;

    private ?int $channel = null;

    /** @return array<string, array{string}> */
    public static function papeis(): array
    {
        return ['admin' => ['admin'], 'supervisor' => ['supervisor'], 'atendente' => ['atendente']];
    }

    /** @param  array<string, mixed>  $attributes */
    private function ticket(array $attributes): Ticket
    {
        return Ticket::factory()->create(['channel_id' => $this->channel ??= Channel::factory()->create()->id] + $attributes);
    }

    private function user(string $role, bool $active): User
    {
        $factory = User::factory();

        return match ($role) {
            'admin' => $factory->admin()->create(['active' => $active]),
            'supervisor' => $factory->supervisor()->create(['active' => $active]),
            default => $factory->create(['active' => $active]),
        };
    }

    #[DataProvider('papeis')]
    public function test_usuario_inativo_nao_ve_ticket_nenhum_em_escopo_nenhum(string $role): void
    {
        $dono = $this->user('atendente', true);
        $this->user($role, true);
        $aberto = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $dono->id, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinute()]);
        $this->ticket(['status' => TicketStatus::ENCERRADO, 'assigned_user_id' => $dono->id]);
        $inativo = $this->user($role, false);

        $this->assertSame(0, Ticket::query()->visibleTo($inativo)->count());
        $this->assertSame(0, Ticket::query()->inHistoryOf($inativo)->count());
        $this->assertSame(0, Ticket::query()->readableBy($inativo)->count());
        $this->assertSame(0, Ticket::query()->slaBreachedFor($inativo)->count());
        $this->assertSame(1, Ticket::query()->slaBreachedFor($dono)->count());
        $this->assertTrue($aberto->is(Ticket::query()->slaBreachedFor($dono)->sole()));
    }

    public function test_supervisor_e_admin_ativos_veem_tudo(): void
    {
        $this->ticket(['status' => TicketStatus::AGUARDANDO]);
        $this->ticket(['status' => TicketStatus::ENCERRADO]);

        foreach (['admin', 'supervisor'] as $role) {
            $user = $this->user($role, true);

            $this->assertSame(1, Ticket::query()->inHistoryOf($user)->count(), $role);
            $this->assertSame(2, Ticket::query()->readableBy($user)->count(), $role);
        }
    }

    public function test_protocolo_do_ticket_usa_o_ano_em_que_ele_foi_aberto(): void
    {
        $this->travelTo('2026-12-19 12:00:00');

        $ticket = $this->ticket(['opened_at' => '2024-03-05 12:00:00']);

        $this->assertSame('2024-000001', $ticket->protocol);
    }

    /** @return array<string, array{?string, ?string, bool}> */
    public static function silencios(): array
    {
        return [
            'sem silêncio' => [null, '2026-12-19 10:00:00', false],
            'sem vencimento' => ['2026-12-19 10:00:00', null, false],
            'silêncio antes do vencimento' => ['2026-12-19 09:59:59', '2026-12-19 10:00:00', false],
            'silêncio no vencimento' => ['2026-12-19 10:00:00', '2026-12-19 10:00:00', true],
            'silêncio depois do vencimento' => ['2026-12-19 10:00:01', '2026-12-19 10:00:00', true],
        ];
    }

    #[DataProvider('silencios')]
    public function test_alarme_silenciado_vale_so_para_o_vencimento_em_que_foi_pedido(?string $mutedAt, ?string $dueAt, bool $expected): void
    {
        $ticket = (new Ticket)->forceFill(['sla_alarm_muted_at' => $mutedAt, 'sla_due_at' => $dueAt]);

        $this->assertSame($expected, $ticket->isSlaAlarmMuted());
    }

    public function test_resposta_humana_zera_toda_a_marca_de_sla_e_guarda_o_inicio_da_espera(): void
    {
        $this->travelTo('2026-12-19 12:00:00');
        $espera = now()->subHour();
        $ticket = $this->ticket([
            'status' => TicketStatus::EM_ATENDIMENTO,
            'waiting_since' => $espera,
            'sla_warn_at' => now()->subMinutes(50),
            'sla_due_at' => now()->subMinutes(40),
            'sla_warned_at' => now()->subMinutes(50),
            'sla_breached_at' => now()->subMinutes(40),
        ]);

        $ticket->recordOutbound(now());
        $ticket->refresh();

        $this->assertNull($ticket->waiting_since);
        $this->assertNull($ticket->sla_warn_at);
        $this->assertNull($ticket->sla_due_at);
        $this->assertNull($ticket->sla_warned_at);
        $this->assertNull($ticket->sla_breached_at);
        $this->assertEquals($espera, $ticket->first_wait_started_at);
        $this->assertEquals(now(), $ticket->first_human_reply_at);
        $this->assertEquals(now(), $ticket->last_outbound_at);
    }
}
