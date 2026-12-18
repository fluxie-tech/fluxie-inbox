<?php

namespace Tests\Feature\Reports;

use App\Livewire\Reports\Index;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

use function array_column;
use function array_filter;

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

    private function screen(string $period = '7'): Testable
    {
        return Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)->set('period', $period);
    }

    /** @return array<string, float|null> percentual por dia da tendência */
    private function percents(Testable $screen): array
    {
        $trend = $screen->viewData('trend');

        return array_column($trend, 'percent', 'day');
    }

    public function test_sete_dias_dao_oito_pontos_com_o_percentual_de_cada_dia_e_o_sem_resposta_sem_valor(): void
    {
        // 27/10: 1 de 2 no SLA (50%, abaixo de 90%); 29/10: 1 de 1 (100%); 28/10 sem resposta medida.
        $this->answered('2026-10-27 13:00:00', 5);
        $this->answered('2026-10-27 14:00:00', 60);
        $this->answered('2026-10-29 13:00:00', 5);

        $percents = $this->percents($this->screen());

        $this->assertCount(8, $percents);
        $this->assertEquals(50, $percents['2026-10-27']);
        $this->assertNull($percents['2026-10-28']);
        $this->assertEquals(100, $percents['2026-10-29']);
    }

    public function test_madrugada_utc_cai_no_dia_anterior_de_brasilia(): void
    {
        // 02:00 UTC de 28/10 é 23:00 de 27/10 em Brasília.
        $this->answered('2026-10-28 02:00:00', 5);

        $percents = $this->percents($this->screen());

        $this->assertEquals(100, $percents['2026-10-27']);
        $this->assertNull($percents['2026-10-28']);
    }

    public function test_em_hoje_o_painel_manda_escolher_7_ou_30_dias(): void
    {
        $this->screen('hoje')
            ->assertSeeText('Escolha 7 ou 30 dias para ver a tendência.')
            ->assertViewHas('trend', null);
    }

    public function test_trinta_dias_dao_31_pontos(): void
    {
        $this->answered('2026-10-29 13:00:00', 5);

        $percents = $this->percents($this->screen('30'));

        $this->assertCount(31, $percents);
        $this->assertArrayHasKey('2026-10-30', $percents);
    }

    public function test_a_linha_visivel_lista_os_dias_abaixo_da_meta_ou_diz_que_todos_cumpriram(): void
    {
        $this->answered('2026-10-27 13:00:00', 5);
        $this->answered('2026-10-27 14:00:00', 60);
        $this->answered('2026-10-28 13:00:00', 60);

        $this->screen()->assertSeeText('Abaixo da meta: 27/10 (50%), 28/10 (0%)');

        Ticket::query()->delete();
        $this->answered('2026-10-29 13:00:00', 5);

        $this->screen()->assertSeeText('Todos os dias na meta ou acima.');
    }

    public function test_o_piso_do_eixo_desce_para_caber_o_menor_valor(): void
    {
        foreach ([60, 60, 5, 5, 60, 60, 5, 60, 60, 5] as $i => $minutes) {
            $this->answered('2026-10-27 '.(13 + $i).':00:00', $minutes);
        }

        // 40% cumprido: o piso desce a 30 e a escala marca 30%.
        $this->screen()->assertSeeText('30%');
    }

    public function test_sem_nenhum_dia_medido_o_painel_diz_e_nao_desenha(): void
    {
        $this->screen()
            ->assertSeeText('Sem respostas medidas no período.')
            ->assertDontSeeText('Todos os dias na meta ou acima.');
    }

    public function test_um_dia_so_medido_tem_um_unico_percentual(): void
    {
        $this->answered('2026-10-29 13:00:00', 5);

        $this->assertCount(1, array_filter($this->percents($this->screen()), fn ($p) => $p !== null));
    }
}
