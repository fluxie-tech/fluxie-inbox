<?php

namespace Tests\Feature\Reports;

use App\Enums\UserRole;
use App\Livewire\Reports\Index;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TrendChartTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->connected()->create();

        // 09:00 de Brasília, sexta 30/10; o SLA padrão é 10 min.
        $this->travelTo(CarbonImmutable::parse('2026-10-30 12:00:00'));
    }

    private function answered(string $openedUtc, int $minutes): void
    {
        $opened = CarbonImmutable::parse($openedUtc);
        Ticket::factory()->for($this->channel)->create([
            'opened_at' => $opened, 'first_wait_started_at' => $opened, 'first_human_reply_at' => $opened->addMinutes($minutes),
        ]);
    }

    private function html(string $period = '7'): string
    {
        // Sem os comentários de bloco do Livewire, para os padrões da tabela casarem.
        return preg_replace('/<!--.*?-->/s', '', Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Index::class)->set('period', $period)->html());
    }

    public function test_sete_dias_dao_oito_pontos_com_o_dia_abaixo_da_meta_marcado_e_o_sem_resposta_sem_ponto(): void
    {
        // 27/10: 1 de 2 no SLA (50%, abaixo de 90%); 29/10: 1 de 1 (100%); 23h30 UTC de 25/10 já é 25/10 em Brasília (20h30).
        $this->answered('2026-10-27 13:00:00', 5);
        $this->answered('2026-10-27 14:00:00', 60);
        $this->answered('2026-10-29 13:00:00', 5);

        $html = $this->html();

        $this->assertSame(8, preg_match_all('#<tr data-day="#', $html));
        $this->assertSame(1, preg_match_all('#<tr data-day="2026-10-27"[^>]*>.*?abaixo da meta#s', $html));
        $this->assertSame(1, preg_match_all('#<td>abaixo da meta</td>#', $html));
        $this->assertSame(2, preg_match_all('#data-testid="trend-dot"#', $html));
        $this->assertSame(1, preg_match_all('#data-testid="trend-below"#', $html));
        $this->assertMatchesRegularExpression('#<tr data-day="2026-10-28"[^>]*><th scope="row">28/10</th><td>sem resposta medida</td>#', $html);
    }

    public function test_madrugada_utc_cai_no_dia_anterior_de_brasilia(): void
    {
        // 02:00 UTC de 28/10 é 23:00 de 27/10 em Brasília.
        $this->answered('2026-10-28 02:00:00', 5);

        $this->assertMatchesRegularExpression('#<tr data-day="2026-10-27"[^>]*><th scope="row">27/10</th><td>100%#', $this->html());
    }

    public function test_em_hoje_o_painel_manda_escolher_7_ou_30_dias(): void
    {
        $html = $this->html('hoje');

        $this->assertStringContainsString('Escolha 7 ou 30 dias para ver a tendência.', $html);
        $this->assertStringNotContainsString('data-testid="trend-chart"', $html);
    }

    public function test_o_svg_do_grafico_nao_tem_texto(): void
    {
        $this->answered('2026-10-27 13:00:00', 5);

        preg_match('#<svg[^>]*data-testid="trend-svg".*?</svg>#s', $this->html(), $svg);

        $this->assertNotEmpty($svg);
        $this->assertStringNotContainsString('<text', $svg[0]);
        $this->assertStringContainsString('preserveAspectRatio="none"', $svg[0]);
        $this->assertStringContainsString('vector-effect="non-scaling-stroke"', $svg[0]);
    }

    public function test_trinta_dias_dao_31_pontos_e_rotulam_o_ultimo_dia(): void
    {
        $this->answered('2026-10-29 13:00:00', 5);

        $html = $this->html('30');

        $this->assertSame(31, preg_match_all('#<tr data-day="#', $html));
        $this->assertMatchesRegularExpression('#class="absolute -translate-x-full"[^>]*left: 100%[^>]*>30/10</span>#', $html);
    }

    public function test_rotulos_das_pontas_ancoram_dentro_do_painel_e_o_eixo_x_tem_respiro_do_eixo_y(): void
    {
        $this->answered('2026-10-29 13:00:00', 5);

        $html = $this->html('30');

        $this->assertMatchesRegularExpression('#class="absolute"[^>]*left: 0%[^>]*>30/09</span>#', $html);
        $this->assertMatchesRegularExpression('#class="absolute -translate-x-1/2"[^>]*>\d\d/\d\d</span>#', $html);
        $this->assertStringContainsString('class="relative mt-3 h-4 text-xs', $html);
    }

    public function test_a_faixa_da_meta_parte_da_meta_e_o_ponto_abaixo_e_vermelho(): void
    {
        $this->answered('2026-10-27 13:00:00', 5);
        $this->answered('2026-10-27 14:00:00', 60);
        $this->answered('2026-10-29 13:00:00', 5);

        $html = $this->html();

        // Piso 40 (menor valor 50%): a meta de 90% fica a 20% do topo da escala 40-100.
        $this->assertMatchesRegularExpression('#<rect x="0" y="16\.67" width="100" height="83\.33"#', $html);
        $this->assertSame(1, preg_match_all('#data-testid="trend-dot"[^>]*bg-danger#', $html));
        $this->assertSame(1, preg_match_all('#data-testid="trend-dot"[^>]*bg-ink#', $html));
    }

    public function test_a_linha_visivel_lista_os_dias_abaixo_da_meta_ou_diz_que_todos_cumpriram(): void
    {
        $this->answered('2026-10-27 13:00:00', 5);
        $this->answered('2026-10-27 14:00:00', 60);
        $this->answered('2026-10-28 13:00:00', 60);

        $this->assertStringContainsString('Abaixo da meta:</span> 27/10 (50%), 28/10 (0%)', $this->html());

        Ticket::query()->delete();
        $this->answered('2026-10-29 13:00:00', 5);

        $this->assertStringContainsString('Todos os dias na meta ou acima.', $this->html());
    }

    public function test_o_piso_do_eixo_desce_para_caber_o_menor_valor(): void
    {
        $this->answered('2026-10-27 13:00:00', 60);
        $this->answered('2026-10-27 14:00:00', 60);
        $this->answered('2026-10-27 15:00:00', 5);
        $this->answered('2026-10-27 16:00:00', 5);
        $this->answered('2026-10-27 17:00:00', 60);
        $this->answered('2026-10-27 18:00:00', 60);
        $this->answered('2026-10-27 19:00:00', 5);
        $this->answered('2026-10-27 20:00:00', 60);
        $this->answered('2026-10-27 21:00:00', 60);
        $this->answered('2026-10-27 22:00:00', 5);

        $html = $this->html();

        // 40% cumprido: piso 30, o ponto fica acima da base (top menor que 100%) e a escala marca 30%.
        $this->assertMatchesRegularExpression('#class="absolute right-0 -translate-y-1/2"[^>]*>30%</span>#', $html);
        $this->assertMatchesRegularExpression('#data-testid="trend-dot"[^>]*top: 85\.71%#', $html);
    }

    public function test_sem_nenhum_dia_medido_o_painel_diz_e_nao_desenha(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('Sem respostas medidas no período.', $html);
        $this->assertStringNotContainsString('data-testid="trend-chart"', $html);
    }

    public function test_um_dia_so_mostra_o_ponto_sem_linha(): void
    {
        $this->answered('2026-10-29 13:00:00', 5);

        $html = $this->html();

        $this->assertSame(1, preg_match_all('#data-testid="trend-dot"#', $html));
        $this->assertStringNotContainsString('<polyline', $html);
    }
}
