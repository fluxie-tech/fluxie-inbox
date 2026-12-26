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

    /** @param  array<string, mixed>  $attributes */
    private function ticket(array $attributes): Ticket
    {
        return Ticket::factory()->create(['channel_id' => $this->channel ??= Channel::factory()->create()->id] + $attributes);
    }

    public function test_usuario_inativo_nao_ve_ticket_nenhum_em_escopo_nenhum(): void
    {
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinute()]);
        $this->ticket(['status' => TicketStatus::ENCERRADO]);
        $vistos = fn (User $user): array => [
            Ticket::query()->visibleTo($user)->count(),
            Ticket::query()->inHistoryOf($user)->count(),
            Ticket::query()->readableBy($user)->count(),
            Ticket::query()->slaBreachedFor($user)->count(),
        ];

        $this->assertSame([2, 1, 2, 1], $vistos(User::factory()->supervisor()->create()));
        $this->assertSame([2, 1, 2, 1], $vistos(User::factory()->admin()->create()));
        $this->assertSame([0, 0, 0, 0], $vistos(User::factory()->supervisor()->create(['active' => false])));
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
            'sem vencimento' => ['2026-12-19 10:00:00', null, false],
            'silêncio antes do vencimento' => ['2026-12-19 09:59:59', '2026-12-19 10:00:00', false],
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
