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
}
