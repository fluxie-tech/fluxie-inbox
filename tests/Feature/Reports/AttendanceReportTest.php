<?php

namespace Tests\Feature\Reports;

use App\Actions\Inbox\ReopenTicket;
use App\Console\Commands\CheckSlaCommand;
use App\Enums\ClosedReason;
use App\Enums\TicketStatus;
use App\Livewire\Reports\Index;
use App\Models\BusinessHour;
use App\Models\Channel;
use App\Models\Holiday;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\AttendanceReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_column;
use function array_fill;
use function array_filter;
use function array_keys;
use function array_values;
use function count;
use function range;
use function str_contains;

class AttendanceReportTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Sector $a;

    private Sector $b;

    private User $ana;

    private User $bia;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-30 12:00:00'));
        $this->channel = Channel::factory()->connected()->create();
        $this->a = Sector::factory()->create(['name' => 'Comercial']);
        $this->b = Sector::factory()->create(['name' => 'Financeiro']);
        $this->ana = User::factory()->create(['name' => 'Ana']);
        $this->bia = User::factory()->create(['name' => 'Bia']);
    }

    /** @param array<string, mixed> $attributes */
    private function ticket(Sector $sector, string $opened, ?string $reply, TicketStatus $status, ?User $agent = null, array $attributes = []): Ticket
    {
        $at = fn (?string $time) => $time === null ? null : CarbonImmutable::parse('2026-10-30 '.$time);

        return Ticket::factory()->for($this->channel)->create([
            'sector_id' => $sector->id,
            'status' => $status,
            'assigned_user_id' => $agent?->id,
            'opened_at' => $at($opened),
            'first_human_reply_at' => $at($reply),
            'first_wait_started_at' => $reply === null ? null : $at($opened),
            ...$attributes,
        ]);
    }

    private function seedTickets(): void
    {
        $this->ticket($this->a, '10:00', '10:05', TicketStatus::ENCERRADO, $this->ana);
        $this->ticket($this->a, '10:10', '10:30', TicketStatus::EM_ATENDIMENTO, $this->ana);
        $this->ticket($this->b, '11:00', '11:02', TicketStatus::ENCERRADO, $this->bia);
        // 11h30 já estourou o SLA de 10 min (venceu 11h40); 11h55 ainda está dentro (vence 12h05).
        $this->ticket($this->b, '11:30', null, TicketStatus::AGUARDANDO, null, ['waiting_since' => CarbonImmutable::parse('2026-10-30 11:30'), 'sla_warn_at' => CarbonImmutable::parse('2026-10-30 11:37:30'), 'sla_due_at' => CarbonImmutable::parse('2026-10-30 11:40')]);
        $this->ticket($this->b, '11:55', null, TicketStatus::AGUARDANDO, null, ['waiting_since' => CarbonImmutable::parse('2026-10-30 11:55'), 'sla_warn_at' => CarbonImmutable::parse('2026-10-30 12:02:30'), 'sla_due_at' => CarbonImmutable::parse('2026-10-30 12:05')]);
        $this->ticket($this->a, '10:00', '10:01', TicketStatus::ENCERRADO, $this->ana, ['opened_at' => now()->subDays(20), 'first_human_reply_at' => now()->subDays(20)->addMinute()]);
    }

    private function report(): array
    {
        return app(AttendanceReport::class)->for(now()->subDays(7)->startOfDay(), now(), 10);
    }

    private function sp(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, 'America/Sao_Paulo')->utc();
    }

    /** Segunda a sexta, 8h às 18h. */
    private function weekdayWindows(): void
    {
        foreach ([1, 2, 3, 4, 5] as $weekday) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '18:00']);
        }
    }

    /** @return array<string, mixed> */
    private function reportFor(string $from, string $to, int $sla = 60): array
    {
        return app(AttendanceReport::class)->for($this->sp($from), $this->sp($to), $sla);
    }

    private function waited(string $started, string $replied, ?User $agent = null, array $attributes = []): Ticket
    {
        return $this->ticket($this->a, '09:00', null, TicketStatus::ENCERRADO, $agent, [
            'opened_at' => $this->sp($started), 'first_wait_started_at' => $this->sp($started), 'first_human_reply_at' => $this->sp($replied), ...$attributes,
        ]);
    }

    public function test_espera_de_sexta_a_noite_ate_segunda_conta_so_o_expediente(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-30 17:30', '2026-11-02 08:20');

        $report = $this->reportFor('2026-10-30 00:00', '2026-11-02 23:00');

        $this->assertSame(3000, $report['median_seconds']);
        $this->assertSame(100.0, $report['sla_percent'], '50 min de expediente cumprem o SLA de 60');
        $this->assertSame([3000], array_column($report['responses'], 'seconds'));
    }

    public function test_resposta_dada_com_a_empresa_fechada_fica_fora_da_mediana_e_do_sla_e_e_contada(): void
    {
        $this->weekdayWindows();
        // Esperou e foi respondido fora do expediente (0 s de relógio): no feriado ou no balanço, daria SLA de 100 % sem ninguém atender.
        $this->waited('2026-10-30 21:00', '2026-10-30 22:00', $this->ana);
        $this->waited('2026-10-30 09:00', '2026-10-30 09:10', $this->ana);

        $report = $this->reportFor('2026-10-30 00:00', '2026-10-30 23:00', 5);

        $this->assertSame(600, $report['median_seconds']);
        $this->assertSame(0.0, $report['sla_percent'], 'só a de 10 min conta, e ela passa do SLA de 5');
        $this->assertSame([600], array_column($report['responses'], 'seconds'));
        $this->assertSame([0], array_keys($report['responses']), 'a lista segue de 0, sem o buraco da resposta tirada');
        $this->assertSame([600], array_column($report['by_agent'], 'median_seconds'));
        $this->assertSame(1, $report['closed_replies']);
    }

    public function test_so_respostas_com_a_empresa_fechada_deixam_os_cartoes_sem_numero(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-31 10:00', '2026-10-31 10:30');

        $report = $this->reportFor('2026-10-30 00:00', '2026-11-01 23:00');

        $this->assertNull($report['median_seconds']);
        $this->assertNull($report['sla_percent']);
        $this->assertSame(1, $report['closed_replies']);
        $this->assertNull(app(AttendanceReport::class)->summary($this->sp('2026-10-30 00:00'), $this->sp('2026-11-01 23:00'), 60)['sla_percent']);
    }

    public function test_agora_conta_quem_espera_a_equipe_e_quem_ja_foi_respondido_sem_automacao_nem_encerrado(): void
    {
        $oldest = CarbonImmutable::parse('2026-10-20 09:00');
        $this->ticket($this->a, '09:00', null, TicketStatus::AGUARDANDO, null, ['waiting_since' => $oldest]);
        $this->ticket($this->b, '10:00', '10:05', TicketStatus::EM_ATENDIMENTO, $this->ana, ['waiting_since' => CarbonImmutable::parse('2026-10-30 11:00')]);
        $this->ticket($this->a, '10:00', '10:05', TicketStatus::EM_ATENDIMENTO, $this->ana);
        $this->ticket($this->a, '10:00', '10:05', TicketStatus::AGUARDANDO, null);
        $this->ticket($this->a, '10:00', null, TicketStatus::PENDENTE, null, ['waiting_since' => CarbonImmutable::parse('2026-10-01 09:00')]);
        $this->ticket($this->a, '10:00', '10:05', TicketStatus::ENCERRADO, $this->ana, ['waiting_since' => CarbonImmutable::parse('2026-10-01 09:00')]);

        $report = $this->report();

        $this->assertSame(2, $report['waiting_now']);
        $this->assertTrue($oldest->equalTo($report['oldest_waiting']));
        $this->assertSame(2, $report['answered_now']);
    }

    public function test_sem_ninguem_esperando_nao_ha_espera_mais_antiga(): void
    {
        $this->ticket($this->a, '10:00', '10:05', TicketStatus::EM_ATENDIMENTO, $this->ana);

        $report = $this->report();

        $this->assertSame([0, null, 1], [$report['waiting_now'], $report['oldest_waiting'], $report['answered_now']]);
    }

    public function test_ticket_sem_inicio_de_espera_medido_fica_fora_dos_numeros(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-30 09:00', '2026-10-30 09:10');
        $this->waited('2026-10-30 09:00', '2026-10-30 12:00', null, ['first_wait_started_at' => null]);

        $report = $this->reportFor('2026-10-30 00:00', '2026-10-30 23:00');

        $this->assertSame(600, $report['median_seconds']);
        $this->assertCount(1, $report['responses']);
        $this->assertSame(2, $report['opened']);
    }

    public function test_tempo_em_pendente_nao_conta(): void
    {
        $this->weekdayWindows();
        // Aberto às 9h, ficou pendente até as 14h; a espera que a resposta atendeu começou às 14h.
        $this->waited('2026-10-30 14:00', '2026-10-30 14:20', null, ['opened_at' => $this->sp('2026-10-30 09:00')]);

        $this->assertSame(1200, $this->reportFor('2026-10-30 00:00', '2026-10-30 23:00')['median_seconds']);
    }

    public function test_mediana_de_tres_e_por_atendente(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-30 09:00', '2026-10-30 09:10', $this->ana);
        $this->waited('2026-10-30 17:30', '2026-11-02 08:20', $this->ana);
        $this->waited('2026-10-30 11:00', '2026-10-30 11:20', $this->bia);

        $report = $this->reportFor('2026-10-30 00:00', '2026-11-02 23:00', 15);

        $this->assertSame(1200, $report['median_seconds']);
        $this->assertSame(33.3, $report['sla_percent'], 'só a de 10 min cumpre o SLA de 15');
        $this->assertSame([1800, 1200], array_column($report['by_agent'], 'median_seconds'));
    }

    public function test_sla_cumprido_por_atendente_usa_as_respostas_dele_e_e_nulo_sem_resposta_medida(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-30 09:00', '2026-10-30 09:10', $this->ana);
        $this->waited('2026-10-30 17:30', '2026-11-02 08:20', $this->ana);
        $this->waited('2026-10-30 11:00', '2026-10-30 11:20', $this->bia);
        $cris = User::factory()->create(['name' => 'Cris']);
        $this->ticket($this->a, '10:00', null, TicketStatus::EM_ATENDIMENTO, $cris);

        $byAgent = $this->reportFor('2026-10-30 00:00', '2026-11-02 23:00', 15)['by_agent'];

        $this->assertSame(['Ana', 'Bia', 'Cris'], array_column($byAgent, 'name'));
        $this->assertSame([$this->ana->id, $this->bia->id, $cris->id], array_column($byAgent, 'id'));
        $this->assertSame([50.0, 0.0, null], array_column($byAgent, 'sla_percent'));
    }

    public function test_mediana_com_numero_par_e_a_media_dos_dois_do_meio_arredondada(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-30 09:00', '2026-10-30 09:10', $this->ana);
        $this->waited('2026-10-30 10:00', '2026-10-30 10:10:01', $this->ana);

        $report = $this->reportFor('2026-10-30 00:00', '2026-10-30 23:00');

        $this->assertSame(601, $report['median_seconds'], '(600 + 601) / 2 = 600,5 arredonda para 601');
        $this->assertSame(601, $report['by_agent'][0]['median_seconds']);
    }

    public function test_importado_fica_fora_do_desempenho_por_atendente(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-30 09:00', '2026-10-30 09:10', $this->ana);
        $this->waited('2026-10-30 09:00', '2026-10-30 09:10', $this->bia, ['closed_reason' => ClosedReason::IMPORTADO]);

        $this->assertSame(['Ana'], array_column($this->reportFor('2026-10-30 00:00', '2026-10-30 23:00')['by_agent'], 'name'));
    }

    public function test_atendente_sem_resposta_medida_fica_com_mediana_nula(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-30 09:00', '2026-10-30 09:10', $this->ana);
        $this->ticket($this->a, '10:00', null, TicketStatus::EM_ATENDIMENTO, $this->bia);

        $byAgent = $this->reportFor('2026-10-30 00:00', '2026-10-30 23:00')['by_agent'];

        $this->assertSame([600, null], array_column($byAgent, 'median_seconds'));
        $this->assertSame(['Ana', 'Bia'], array_column($byAgent, 'name'));
    }

    public function test_importado_fica_fora_das_respostas(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-30 09:00', '2026-10-30 09:10', null, ['closed_reason' => ClosedReason::IMPORTADO]);

        $report = $this->reportFor('2026-10-30 00:00', '2026-10-30 23:00');

        $this->assertSame([], $report['responses']);
        $this->assertNull($report['median_seconds']);
        $this->assertNull($report['sla_percent']);
    }

    public function test_totais_mediana_sla_e_vencidos(): void
    {
        $this->seedTickets();

        $report = $this->report();

        $this->assertSame(5, $report['opened']);
        $this->assertSame(300, $report['median_seconds']);
        $this->assertSame(66.7, $report['sla_percent']);
        $this->assertSame(1, $report['overdue'], 'só o ticket que estourou o vencimento do SLA conta');
    }

    public function test_quem_espera_traz_o_inicio_da_espera_e_o_vencimento_de_cada_ticket(): void
    {
        $this->seedTickets();

        $prazos = [];

        foreach ($this->report()['waiting'] as $row) {
            $prazos[$row['since']->format('H:i')] = $row['due']->format('H:i');
        }

        $this->assertSame('11:40', $prazos['11:30']);
    }

    public function test_ticket_importado_nao_entra_no_relatorio_de_atendimento(): void
    {
        $this->seedTickets();
        $this->ticket($this->a, '09:00', '09:01', TicketStatus::ENCERRADO, $this->ana, ['closed_reason' => ClosedReason::IMPORTADO]);

        $report = $this->report();

        $this->assertSame(5, $report['opened']);
        $this->assertSame(300, $report['median_seconds']);
        $this->assertSame([['name' => 'Financeiro', 'count' => 3], ['name' => 'Comercial', 'count' => 2]], $report['by_sector']);
    }

    public function test_volume_por_setor_e_desempenho_por_atendente(): void
    {
        $this->seedTickets();

        $report = $this->report();

        $this->assertSame([['name' => 'Financeiro', 'count' => 3], ['name' => 'Comercial', 'count' => 2]], $report['by_sector']);
        $this->assertSame([
            ['id' => $this->ana->id, 'name' => 'Ana', 'assigned' => 2, 'closed' => 1, 'median_seconds' => 750, 'sla_percent' => 50.0],
            ['id' => $this->bia->id, 'name' => 'Bia', 'assigned' => 1, 'closed' => 1, 'median_seconds' => 120, 'sla_percent' => 100.0],
        ], $report['by_agent']);
    }

    public function test_ticket_reaberto_e_encerrado_de_novo_conta_uma_vez_no_nome_de_quem_ficou_com_ele(): void
    {
        $this->bia->sectors()->attach($this->a->id);
        $ticket = $this->ticket($this->a, '10:00', '10:05', TicketStatus::ENCERRADO, $this->ana, ['closed_at' => now()->subHour(), 'closed_reason' => ClosedReason::MANUAL]);

        $this->assertTrue((new ReopenTicket)($ticket, $this->bia));
        $ticket->refresh()->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now(), 'closed_reason' => ClosedReason::MANUAL])->save();

        $report = $this->report();

        $this->assertSame([['name' => 'Comercial', 'count' => 1]], $report['by_sector']);
        $this->assertSame([['id' => $this->bia->id, 'name' => 'Bia', 'assigned' => 1, 'closed' => 1, 'median_seconds' => 300, 'sla_percent' => 100.0]], $report['by_agent']);
    }

    public function test_periodo_sem_tickets_nao_divide_por_zero(): void
    {
        $report = $this->report();

        $this->assertSame(0, $report['opened']);
        $this->assertNull($report['median_seconds']);
        $this->assertNull($report['sla_percent']);
        $this->assertSame(0, $report['overdue']);
        $this->assertSame([], $report['by_sector']);
        $this->assertSame([], $report['by_agent']);
    }

    public function test_hoje_comeca_a_meia_noite_de_sao_paulo_e_nao_de_utc(): void
    {
        // 22h em Brasília de 30/10 já é 01h UTC de 31/10.
        $this->travelTo(CarbonImmutable::parse('2026-10-31 01:00:00'));
        $this->ticket($this->a, '12:00', null, TicketStatus::AGUARDANDO, null, ['opened_at' => CarbonImmutable::parse('2026-10-30 12:00:00')]);
        $this->ticket($this->a, '12:00', null, TicketStatus::AGUARDANDO, null, ['opened_at' => CarbonImmutable::parse('2026-10-30 02:00:00')]);

        $opened = Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->set('period', 'hoje')->viewData('data')['opened'];

        $this->assertSame(1, $opened, 'só o ticket aberto às 09h de Brasília é de hoje');
    }

    private function answered(int $hoursAgo, int $minutes, ?string $reason = null): void
    {
        $opened = now()->subHours($hoursAgo);
        $this->ticket($this->a, '09:00', null, TicketStatus::ENCERRADO, $this->ana, [
            'opened_at' => $opened, 'first_wait_started_at' => $opened, 'first_human_reply_at' => $opened->addMinutes($minutes), 'closed_reason' => $reason,
        ]);
    }

    /** @return array<string, array{string, list<int>, string}> */
    public static function comparisonPeriods(): array
    {
        // Atuais: 5 e 20 min. Anterior: 10 min. O de 13h UTC de ontem (10h em Brasília) passa da hora de agora e fica fora do "ontem até agora".
        return [
            'hoje' => ['hoje', [2, 1], 'ontem até agora'],
            '7' => ['7', [24, 48], 'os 7 dias anteriores'],
            '30' => ['30', [24, 48], 'os 30 dias anteriores'],
        ];
    }

    /** @param list<int> $current */
    #[DataProvider('comparisonPeriods')]
    public function test_cartoes_comparam_com_o_periodo_anterior(string $period, array $current, string $label): void
    {
        $this->answered($current[0], 5);
        $this->answered($current[1], 20);
        $this->answered($period === 'hoje' ? 25 : ($period === '7' ? 192 : 960), 10);
        if ($period === 'hoje') {
            $this->answered(23, 1);
        }

        $notes = Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->set('period', $period)->viewData('notes');

        $this->assertSame(["+100 % sobre {$label}", "+25 % sobre {$label}", "−50 pontos sobre {$label}"], [$notes['opened']['text'], $notes['median']['text'], $notes['sla']['text']]);
        $this->assertSame(['up', 'up', 'down'], [$notes['opened']['direction'], $notes['median']['direction'], $notes['sla']['direction']]);
    }

    public function test_sem_ticket_no_periodo_anterior_nao_ha_nota(): void
    {
        $this->answered(24, 5);

        $notes = Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->viewData('notes');

        $this->assertSame([null, null, null], [$notes['opened'], $notes['median'], $notes['sla']]);
    }

    public function test_mediana_anterior_nula_fica_sem_nota_e_aberto_segue(): void
    {
        $this->answered(24, 5);
        $this->ticket($this->a, '09:00', null, TicketStatus::AGUARDANDO, null, ['opened_at' => now()->subDays(8)]);

        $notes = Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->viewData('notes');

        $this->assertSame(['igual aos 7 dias anteriores', null, null], [$notes['opened']['text'], $notes['median'], $notes['sla']]);
        $this->assertNull($notes['opened']['direction']);
    }

    public function test_importado_do_periodo_anterior_nao_conta_na_comparacao(): void
    {
        $this->answered(24, 5);
        $this->answered(192, 5, ClosedReason::IMPORTADO->value);

        $this->assertNull(Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->viewData('notes')['opened']);
    }

    /** A seta diz o sentido; `better` diz se é bom: mediana que desce e SLA que sobe melhoram, e atendimentos não são bons nem ruins. */
    public function test_comparacao_diz_se_melhorou_ou_piorou_pelo_sentido_da_metrica(): void
    {
        $this->answered(24, 10);
        $this->answered(192, 20);
        $this->answered(200, 20);

        $notes = $this->notesFor();

        $this->assertSame([null, true, true], [$notes['opened']['better'], $notes['median']['better'], $notes['sla']['better']]);
        Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)
            ->assertSeeHtml('data-stat-judgement')
            ->assertSee('melhor ·');
    }

    private function notesFor(): array
    {
        return Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->viewData('notes');
    }

    public function test_queda_usa_o_sinal_de_menos_de_verdade(): void
    {
        $this->answered(24, 10);
        $this->answered(192, 20);
        $this->answered(200, 20);

        $notes = $this->notesFor();

        $this->assertSame(['−50 % sobre os 7 dias anteriores', '−50 % sobre os 7 dias anteriores', '+100 pontos sobre os 7 dias anteriores'], [$notes['opened']['text'], $notes['median']['text'], $notes['sla']['text']]);
    }

    public function test_sem_diferenca_a_nota_diz_igual(): void
    {
        $this->answered(24, 10);
        $this->answered(192, 10);

        $this->assertSame(array_fill(0, 3, 'igual aos 7 dias anteriores'), array_column($this->notesFor(), 'text'));
    }

    public function test_um_ponto_de_diferenca_no_singular(): void
    {
        // Atual 5 de 7 cumprem (71,4%); anterior 7 de 10 (70,0%).
        foreach ([5, 5, 5, 5, 5, 20, 20] as $minutes) {
            $this->answered(24, $minutes);
        }
        foreach ([5, 5, 5, 5, 5, 5, 5, 20, 20, 20] as $minutes) {
            $this->answered(192, $minutes);
        }

        $this->assertSame('+1 ponto sobre os 7 dias anteriores', $this->notesFor()['sla']['text']);
    }

    public function test_ticket_aberto_exatamente_no_inicio_conta_so_no_periodo_atual(): void
    {
        // 7 dias: o início é 00h de Brasília de 23/10 (03h UTC).
        $this->answered(0, 5);
        Ticket::query()->update(['opened_at' => CarbonImmutable::parse('2026-10-23 03:00:00'), 'first_wait_started_at' => CarbonImmutable::parse('2026-10-23 03:00:00'), 'first_human_reply_at' => CarbonImmutable::parse('2026-10-23 03:05:00')]);

        $page = Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class);

        $this->assertSame(1, $page->viewData('data')['opened']);
        $this->assertSame([null, null, null], array_values($page->viewData('notes')));
    }

    public function test_o_periodo_anterior_tem_o_tamanho_do_atual(): void
    {
        // Os 7 dias vão de 00h de Brasília de 23/10 até agora (7 dias e 9 h): o anterior começa 15/10 às 18h UTC.
        $this->answered(24, 5);
        $this->answered(30, 5);
        $this->answered(192, 5);
        $this->answered(400, 5);

        $this->assertSame('+100 % sobre os 7 dias anteriores', $this->notesFor()['opened']['text']);
    }

    /** @return array<string, array{int, int, string}> */
    public static function arredondamentos(): array
    {
        return [
            'sobe 33,3' => [4, 3, '+33 %'],
            'sobe 66,7' => [5, 3, '+67 %'],
            'cai 33,3' => [2, 3, '−33 %'],
            'cai 66,7' => [1, 3, '−67 %'],
        ];
    }

    #[DataProvider('arredondamentos')]
    public function test_a_variacao_em_porcentagem_arredonda_para_o_inteiro_mais_proximo(int $atual, int $anterior, string $texto): void
    {
        foreach (range(1, $atual) as $n) {
            $this->answered(24 + $n, 5);
        }
        foreach (range(1, $anterior) as $n) {
            $this->answered(190 + $n, 5);
        }

        $this->assertSame("{$texto} sobre os 7 dias anteriores", $this->notesFor()['opened']['text']);
    }

    public function test_os_pontos_de_sla_arredondam_para_o_inteiro_mais_proximo(): void
    {
        // Atual 8 de 11 cumprem (72,7%); anterior 7 de 10 (70,0%): 2,7 pontos viram 3.
        foreach ([...array_fill(0, 8, 5), 20, 20, 20] as $n => $minutes) {
            $this->answered(24 + $n, $minutes);
        }
        foreach ([...array_fill(0, 7, 5), 20, 20, 20] as $n => $minutes) {
            $this->answered(192 + $n, $minutes);
        }

        $this->assertSame('+3 pontos sobre os 7 dias anteriores', $this->notesFor()['sla']['text']);
    }

    public function test_hoje_sem_diferenca_diz_igual_a_ontem_ate_agora(): void
    {
        $this->answered(2, 10);
        $this->answered(26, 10);

        $notes = Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->set('period', 'hoje')->viewData('notes');

        $this->assertSame(array_fill(0, 3, 'igual a ontem até agora'), array_column($notes, 'text'));
    }

    /** @return array<string, array{string, int, int}> */
    public static function janelasDeDias(): array
    {
        return ['7 dias' => ['7', 168, 178], '30 dias' => ['30', 720, 744]];
    }

    #[DataProvider('janelasDeDias')]
    public function test_o_periodo_conta_desde_a_meia_noite_do_primeiro_dia(string $period, int $dentro, int $fora): void
    {
        // Agora é 09h em Brasília: o 1º dia do período começa à meia-noite de lá (7 dias: 177 h atrás; 30 dias: 729 h).
        $this->answered($dentro, 5);
        $this->answered($fora, 5);

        $page = Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->set('period', $period);

        $this->assertSame(1, $page->viewData('data')['opened']);
    }

    public function test_periodo_desconhecido_na_url_vale_7_dias(): void
    {
        $this->answered(168, 5);
        $this->answered(178, 5);

        $page = Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->set('period', 'xyz');

        $this->assertSame(1, $page->viewData('data')['opened']);
    }

    /** @return array<string, array{int, bool}> */
    public static function batidas(): array
    {
        return [
            'agora' => [0, false],
            'exatamente 3 minutos' => [180, false],
            '3 minutos e 1 segundo' => [181, true],
            'mais de uma hora' => [3600, true],
        ];
    }

    #[DataProvider('batidas')]
    public function test_aviso_de_rotina_parada_depois_de_tres_minutos_sem_batida(int $segundos, bool $parada): void
    {
        config(['cache.default' => 'array']);
        Cache::forever(CheckSlaCommand::HEARTBEAT, now()->getTimestamp() - $segundos);
        $supervisor = User::factory()->supervisor()->create();

        $this->assertSame($parada, Livewire::actingAs($supervisor)->test(Index::class)->viewData('schedulerStale'));

        // O Redis devolve o número como texto.
        Cache::forever(CheckSlaCommand::HEARTBEAT, (string) (now()->getTimestamp() - $segundos));

        $this->assertSame($parada, Livewire::actingAs($supervisor)->test(Index::class)->viewData('schedulerStale'));
    }

    public function test_sem_batida_a_rotina_conta_como_parada(): void
    {
        config(['cache.default' => 'array']);
        Cache::forget(CheckSlaCommand::HEARTBEAT);

        $this->assertTrue(Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->viewData('schedulerStale'));
    }

    /** @return array<string, array{int|null, string}> */
    public static function duracoes(): array
    {
        return [
            'sem dado' => [null, '—'],
            'zero' => [0, '0 min 0 s'],
            'menos de um minuto' => [59, '0 min 59 s'],
            'um minuto' => [60, '1 min 0 s'],
            'minutos e segundos' => [192, '3 min 12 s'],
            'quase uma hora' => [3540, '59 min 0 s'],
        ];
    }

    #[DataProvider('duracoes')]
    public function test_duracao_em_minutos_e_segundos_ou_travessao(?int $segundos, string $texto): void
    {
        $this->assertSame($texto, Index::duration($segundos));
    }

    public function test_resposta_do_instante_final_entra_em_for_e_fica_fora_de_summary_e_traz_o_atendente(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-30 10:00', '2026-10-30 10:01', $this->ana);
        $this->waited('2026-10-30 11:00', '2026-10-30 11:02', $this->bia);
        $from = $this->sp('2026-10-30 10:00');
        $to = $this->sp('2026-10-30 11:00');

        $report = app(AttendanceReport::class)->for($from, $to, 60);

        $this->assertSame([60 => $this->ana->id, 120 => $this->bia->id], array_column($report['responses'], 'agent_id', 'seconds'));
        $this->assertSame(2, $report['opened']);
        $this->assertSame([['name' => 'Comercial', 'count' => 2]], $report['by_sector']);
        $this->assertSame(['Ana', 'Bia'], array_column($report['by_agent'], 'name'));
        $this->assertSame(['opened' => 1, 'median_seconds' => 60, 'sla_percent' => 100.0], app(AttendanceReport::class)->summary($from, $to, 60));
    }

    public function test_resposta_de_ticket_sem_atendente_tem_agent_id_nulo(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-30 10:30', '2026-10-30 10:33');

        $report = $this->reportFor('2026-10-30 00:00', '2026-10-30 23:00');

        $this->assertSame([180 => null], array_column($report['responses'], 'agent_id', 'seconds'));
    }

    public function test_sla_de_1_minuto_cumpre_com_60_s_e_nao_com_61_s_no_cartao_e_no_dia(): void
    {
        $this->weekdayWindows();
        $this->waited('2026-10-30 10:00', '2026-10-30 10:01:00');
        $this->waited('2026-10-30 10:00', '2026-10-30 10:01:01');
        $from = $this->sp('2026-10-30 00:00');
        $to = $this->sp('2026-10-30 23:00');
        $report = app(AttendanceReport::class);

        $this->assertSame(50.0, $report->summary($from, $to, 1)['sla_percent']);
        $this->assertSame(50.0, $report->dailySla($report->for($from, $to, 1)['responses'], 1, $from, $to)[0]['percent']);
    }

    /** @return array<string, array{int, int, int, int, int}> */
    public static function waitingCounts(): array
    {
        return [
            'estourados e perto passam do limite' => [30, 25, 50, 30, 5],
            'estourados já enchem o limite' => [50, 3, 50, 50, 3],
            'poucos' => [2, 3, 5, 2, 0],
        ];
    }

    #[DataProvider('waitingCounts')]
    public function test_lista_de_espera_para_em_50_com_estourados_primeiro_e_conta_o_resto(int $overdue, int $near, int $rows, int $overdueRows, int $more): void
    {
        $waiting = ['status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subMinutes(30)];
        Ticket::factory()->count($overdue)->for($this->channel)->create([...$waiting, 'sla_warn_at' => now()->subMinutes(20), 'sla_due_at' => now()->subMinutes(10)]);
        Ticket::factory()->count($near)->for($this->channel)->create([...$waiting, 'sla_warn_at' => now()->subMinutes(5), 'sla_due_at' => now()->addMinutes(5)]);

        $report = $this->report();

        $this->assertCount($rows, $report['waiting']);
        $this->assertSame($overdueRows, count(array_filter($report['waiting'], fn (array $row): bool => $row['state'] === 'estourou')));
        $this->assertSame($more, $report['waiting_more']);
    }

    public function test_lista_de_espera_carrega_os_contatos_de_uma_vez_por_consulta(): void
    {
        $waiting = ['status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subMinutes(30)];
        Ticket::factory()->count(3)->for($this->channel)->create([...$waiting, 'sla_warn_at' => now()->subMinutes(20), 'sla_due_at' => now()->subMinutes(10)]);
        Ticket::factory()->count(3)->for($this->channel)->create([...$waiting, 'sla_warn_at' => now()->subMinutes(5), 'sla_due_at' => now()->addMinutes(5)]);

        DB::enableQueryLog();
        $this->report();

        $contactQueries = array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], 'from "contacts"'));
        $this->assertCount(2, $contactQueries, 'uma consulta de contatos por lista (estourados e perto), não uma por ticket');
    }

    public function test_so_supervisor_e_admin_abrem_a_pagina(): void
    {
        $this->actingAs(User::factory()->create())->get('/relatorios')->assertForbidden();
        $this->actingAs(User::factory()->supervisor()->create())->get('/relatorios')->assertOk();
    }

    public function test_a_pagina_mostra_os_numeros_e_troca_de_periodo(): void
    {
        $this->seedTickets();
        $this->ticket($this->a, '09:00', '09:03', TicketStatus::ENCERRADO, $this->ana, ['opened_at' => now()->subDays(10), 'first_human_reply_at' => now()->subDays(10)->addMinutes(3)]);

        $page = Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class);

        $page->assertSet('period', '7')->assertSee('Comercial')->assertSee('Ana')->assertSee('5 min 0 s')->assertSee('66,7%');
        $page->set('period', '30')->assertSee('6');
        $page->set('period', 'hoje')->assertSee('Atendimentos');
    }

    public function test_a_pagina_mostra_quem_espera_agora_e_quantas_respostas_foram_com_a_empresa_fechada(): void
    {
        $this->weekdayWindows();
        $this->ticket($this->a, '09:00', null, TicketStatus::AGUARDANDO, null, ['waiting_since' => now()->subDays(3)]);
        // 11h UTC é 8h em Brasília: a resposta gasta 5 min de expediente e conta.
        $this->ticket($this->a, '11:00', '11:05', TicketStatus::EM_ATENDIMENTO, $this->ana);
        $this->waited('2026-10-29 21:00', '2026-10-29 22:00');
        $this->waited('2026-10-29 22:00', '2026-10-29 23:00');

        Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)
            ->assertSeeText('Esperando resposta agora')->assertSeeText('mais antiga há 3 d')
            ->assertSeeText('Respondidos, aguardam o cliente')
            ->assertSeeText('2 respostas com a empresa fechada não contam');
    }

    /**
     * Cada linha: setor ('a', 'b' ou null = Fila geral), minutos desde a resposta, espera em segundos, atributos extras.
     * O ticket fica respondido `$ago` minutos antes de agora (12h UTC) e esperou `$wait` s antes disso.
     *
     * @return array<string, array{list<array{string|null, int, int, array<string, mixed>}>, string|null, int|null}>
     */
    public static function medianScenarios(): array
    {
        $three = [['a', 10, 60, []], ['a', 20, 180, []], ['a', 30, 300, []]];

        return [
            'três respostas no setor dão a mediana' => [$three, 'a', 180],
            'duas respostas não bastam' => [[['a', 10, 60, []], ['a', 20, 180, []]], 'a', null],
            'resposta de outro setor não entra' => [[...$three, ['b', 15, 9000, []]], 'a', 180],
            'sem setor soma todos e a Fila geral' => [[['a', 10, 60, []], ['b', 20, 180, []], [null, 30, 300, []]], null, 180],
            'resposta de antes da janela fica fora' => [[...$three, ['a', 180, 3000, []]], 'a', 180],
            'importado fica fora' => [[...$three, ['a', 15, 3000, ['closed_reason' => ClosedReason::IMPORTADO]]], 'a', 180],
            'sem início de espera medido fica fora' => [[...$three, ['a', 15, 3000, ['first_wait_started_at' => null]]], 'a', 180],
            'sem resposta humana (só a Automação) fica fora' => [[...$three, ['a', 15, 3000, ['first_human_reply_at' => null]]], 'a', 180],
            'amostra de 0 s fica fora da mediana' => [[...$three, ['a', 15, 0, []]], 'a', 180],
            'cinco respostas fora de ordem dão a do meio' => [[['a', 10, 300, []], ['a', 20, 60, []], ['a', 30, 180, []], ['a', 40, 240, []], ['a', 50, 120, []]], 'a', 180],
            'quatro respostas com soma par dão a média exata' => [[['a', 10, 240, []], ['a', 20, 60, []], ['a', 30, 180, []], ['a', 40, 120, []]], 'a', 150],
            'quatro respostas com soma ímpar arredondam a metade para cima' => [[['a', 10, 240, []], ['a', 20, 60, []], ['a', 30, 180, []], ['a', 40, 121, []]], 'a', 151],
            'amostra de 0 s não conta para o mínimo' => [[['a', 10, 0, []], ['a', 20, 60, []], ['a', 30, 180, []]], 'a', null],
        ];
    }

    /**
     * @param  list<array{string|null, int, int, array<string, mixed>}>  $tickets
     */
    #[DataProvider('medianScenarios')]
    public function test_mediana_da_primeira_resposta_recente(array $tickets, ?string $sector, ?int $expected): void
    {
        $sectors = ['a' => $this->a, 'b' => $this->b, null => null];

        foreach ($tickets as [$key, $ago, $wait, $extra]) {
            $replied = now()->subMinutes($ago);
            $this->ticket($sectors[$key] ?? $this->a, '09:00', null, TicketStatus::ENCERRADO, null, [
                'sector_id' => $sectors[$key]?->id,
                'opened_at' => $replied->subSeconds($wait),
                'first_wait_started_at' => $replied->subSeconds($wait),
                'first_human_reply_at' => $replied,
                ...$extra,
            ]);
        }

        $this->assertSame($expected, app(AttendanceReport::class)->medianFirstResponse($sectors[$sector], CarbonInterval::hours(2)));
    }

    public function test_espera_que_comecou_antes_da_abertura_conta_so_do_abrir(): void
    {
        $this->weekdayWindows();
        // Quinta-feira (29/10) é feriado que fecha: a espera de 17h de quinta só conta a partir das 8h de sexta (agora são 9h em Brasília).
        Holiday::create(['date' => '2026-10-29', 'name' => 'Feriado', 'closes' => true]);

        foreach (['08:05', '08:10', '08:20'] as $reply) {
            $this->waited('2026-10-29 17:00', '2026-10-30 '.$reply);
        }

        $this->assertSame(600, app(AttendanceReport::class)->medianFirstResponse($this->a, CarbonInterval::hours(2)));
    }
}
