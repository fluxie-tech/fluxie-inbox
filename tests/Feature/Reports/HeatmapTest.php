<?php

namespace Tests\Feature\Reports;

use App\Enums\ClosedReason;
use App\Enums\MessageDirection;
use App\Livewire\Reports\Index;
use App\Models\BusinessHour;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\AttendanceReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

use function array_column;
use function array_fill;
use function array_map;
use function preg_match_all;
use function range;

class HeatmapTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-30 12:00:00'));
        $this->ticket = Ticket::factory()->for(Channel::factory()->connected()->create())->create();
    }

    private function message(string $utc, MessageDirection $direction = MessageDirection::IN, ?Ticket $ticket = null): void
    {
        Message::factory()->create(['ticket_id' => ($ticket ?? $this->ticket)->id, 'direction' => $direction, 'sent_at' => CarbonImmutable::parse($utc)]);
    }

    /** @return array{rows: list<array{day: string, cells: list<array{hour: string, count: int, business: bool}>}>, max: int} */
    private function heatmap(): array
    {
        return app(AttendanceReport::class)->heatmap(now()->subDays(10), now());
    }

    /** @return array{hour: string, count: int, business: bool} */
    private function cell(string $day, string $hour): array
    {
        $row = collect($this->heatmap()['rows'])->firstWhere('day', $day);

        return collect($row['cells'])->firstWhere('hour', $hour);
    }

    public function test_a_grade_tem_sete_dias_de_segunda_a_domingo_e_as_colunas_de_7h_a_20h_mais_fora(): void
    {
        $rows = $this->heatmap()['rows'];

        $this->assertSame(['seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'], array_column($rows, 'day'));
        $this->assertSame([...array_map(fn (int $h): string => $h.'h', range(7, 20)), 'fora'], array_column($rows[0]['cells'], 'hour'));

        foreach ($rows as $row) {
            $this->assertSame(array_fill(0, 15, 0), array_column($row['cells'], 'count'), 'sem mensagem, toda célula é 0');
        }
    }

    public function test_a_hora_vem_no_fuso_de_exibicao_e_a_madrugada_cai_em_fora_no_dia_anterior(): void
    {
        // 02:30 UTC de segunda é 23:30 de domingo em Brasília; 13:00 UTC de terça é 10:00.
        $this->message('2026-10-26 02:30:00');
        $this->message('2026-10-27 13:00:00');

        $this->assertSame(1, $this->cell('dom', 'fora')['count']);
        $this->assertSame(0, $this->cell('seg', 'fora')['count']);
        $this->assertSame(1, $this->cell('ter', '10h')['count']);
        $this->assertSame(1, $this->heatmap()['max']);
    }

    public function test_so_mensagem_recebida_de_ticket_nao_importado_conta(): void
    {
        $imported = Ticket::factory()->for($this->ticket->channel)->create(['closed_reason' => ClosedReason::IMPORTADO]);
        $this->message('2026-10-27 13:00:00', MessageDirection::OUT);
        $this->message('2026-10-27 13:00:00', ticket: $imported);
        $this->message('2026-10-27 13:10:00');
        $this->message('2026-10-27 13:20:00');

        $this->assertSame(2, $this->cell('ter', '10h')['count']);
        $this->assertSame(2, $this->heatmap()['max']);
    }

    public function test_mensagem_fora_do_periodo_nao_conta(): void
    {
        $this->message('2026-10-01 13:00:00');

        $this->assertSame(0, $this->heatmap()['max']);
    }

    public function test_horario_comercial_e_a_hora_inteira_dentro_de_uma_faixa_do_dia(): void
    {
        BusinessHour::create(['weekday' => 2, 'opens_at' => '08:30', 'closes_at' => '12:00']);
        BusinessHour::create(['weekday' => 2, 'opens_at' => '13:00', 'closes_at' => '18:00']);

        $this->assertFalse($this->cell('ter', '8h')['business']);
        $this->assertTrue($this->cell('ter', '9h')['business']);
        $this->assertTrue($this->cell('ter', '11h')['business']);
        $this->assertFalse($this->cell('ter', '12h')['business']);
        $this->assertTrue($this->cell('ter', '13h')['business'], 'a faixa que abre em ponto marca a própria hora');
        $this->assertTrue($this->cell('ter', '17h')['business']);
        $this->assertFalse($this->cell('ter', '18h')['business']);
        $this->assertFalse($this->cell('qua', '10h')['business']);
        $this->assertFalse($this->cell('ter', 'fora')['business']);
    }

    public function test_6h_e_21h_de_brasilia_caem_em_fora_e_7h_e_20h_ficam_nas_colunas(): void
    {
        // 09:30 UTC de terça é 06:30; 10:30 é 07:30; 23:30 é 20:30; 00:30 de quarta é 21:30 de terça.
        foreach (['2026-10-27 09:30:00', '2026-10-28 00:30:00'] as $utc) {
            $this->message($utc);
        }
        $this->message('2026-10-27 10:30:00');
        $this->message('2026-10-27 23:30:00');

        $this->assertSame(2, $this->cell('ter', 'fora')['count']);
        $this->assertSame(1, $this->cell('ter', '7h')['count']);
        $this->assertSame(1, $this->cell('ter', '20h')['count']);
    }

    public function test_faixa_que_fecha_as_21h_marca_20h_e_a_que_fecha_as_20h30_nao(): void
    {
        BusinessHour::create(['weekday' => 2, 'opens_at' => '08:00', 'closes_at' => '21:00']);
        BusinessHour::create(['weekday' => 3, 'opens_at' => '08:00', 'closes_at' => '20:30']);

        $this->assertTrue($this->cell('ter', '20h')['business']);
        $this->assertTrue($this->cell('qua', '19h')['business']);
        $this->assertFalse($this->cell('qua', '20h')['business']);
    }

    public function test_a_tela_mostra_o_mapa_com_tabela_de_sete_linhas_e_a_dica_da_celula(): void
    {
        BusinessHour::create(['weekday' => 2, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $this->message('2026-10-27 13:00:00');
        $this->message('2026-10-27 13:30:00');

        $html = Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->html();

        $this->assertStringContainsString('Mensagens recebidas por hora', $html);
        $this->assertStringContainsString('title="ter 10h: 2 mensagens"', $html);
        $this->assertSame(7, preg_match_all('#<tr><th scope="row">(seg|ter|qua|qui|sex|sáb|dom)</th>#', $html));
        $this->assertStringContainsString('inset 0 -2px 0 var(--color-ok)', $html);
    }
}
