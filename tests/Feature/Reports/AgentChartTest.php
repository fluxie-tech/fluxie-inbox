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

class AgentChartTest extends TestCase
{
    use RefreshDatabase;

    /** @param list<array{name: string, seconds: int|null}> $rows */
    private function chart(array $rows, int $sla = 600): string
    {
        return $this->blade('<x-agent-chart caption="Mediana" :rows="$rows" :sla-seconds="$sla" />', ['rows' => $rows, 'sla' => $sla])->__toString();
    }

    public function test_abaixo_igual_e_acima_do_sla_tem_marca_ponto_e_situacao_certos(): void
    {
        $html = $this->chart([
            ['name' => 'Ana', 'seconds' => 252],
            ['name' => 'Bia', 'seconds' => 600],
            ['name' => 'Caio', 'seconds' => 1200],
        ]);

        $this->assertSame(3, preg_match_all('#data-testid="agent-dot"#', $html));
        $this->assertSame(3, preg_match_all('#data-testid="agent-sla-mark"#', $html));
        $this->assertSame(1, preg_match_all('#data-testid="agent-dot"[^>]*bg-danger#', $html));
        $this->assertSame(2, preg_match_all('#data-testid="agent-dot"[^>]*bg-ink#', $html));
        $this->assertStringContainsString('4 min 12 s', $html);
        $this->assertSame(1, preg_match_all('#<td>acima do SLA</td>#', $html));
        $this->assertSame(2, preg_match_all('#<td>dentro do SLA</td>#', $html));
        $this->assertStringContainsString('acima do SLA</span>', $html);
    }

    public function test_a_escala_vai_de_zero_ao_maior_entre_sla_vezes_um_e_meio_e_a_mediana_em_passos_de_5_min(): void
    {
        // SLA 10 min: 15 min. Mediana de 22 min sobe para 25 min; o SLA (10 de 25) fica a 40 % e o ponto a 88 %.
        $html = $this->chart([['name' => 'Caio', 'seconds' => 1320]]);

        $this->assertMatchesRegularExpression('#data-testid="agent-sla-mark"[^>]*left: clamp\(6px, 40%#', $html);
        $this->assertMatchesRegularExpression('#data-testid="agent-dot"[^>]*left: clamp\(6px, 88%#', $html);
        $this->assertMatchesRegularExpression('#>25 min</span>#', $html);

        $this->assertMatchesRegularExpression('#data-testid="agent-sla-mark"[^>]*left: clamp\(6px, 66\.67%#', $this->chart([['name' => 'Ana', 'seconds' => 60]]));
    }

    public function test_sem_mediana_mostra_traco_sem_ponto(): void
    {
        $html = $this->chart([['name' => 'Ana', 'seconds' => 252], ['name' => 'Bia', 'seconds' => null]]);

        $this->assertSame(1, preg_match_all('#data-testid="agent-dot"#', $html));
        $this->assertStringContainsString('sem resposta medida', $html);
        $this->assertMatchesRegularExpression('#data-testid="agent-value"[^>]*>—</span>#', $html);
    }

    public function test_o_volume_por_setor_fica_contido_e_o_grafico_entra_no_painel_de_atendentes(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-30 12:00:00'));
        $agent = User::factory()->create(['name' => 'Ana']);
        $opened = CarbonImmutable::parse('2026-10-30 11:00:00');
        Ticket::factory()->for(Channel::factory()->connected()->create())->create([
            'assigned_user_id' => $agent->id, 'opened_at' => $opened, 'first_wait_started_at' => $opened, 'first_human_reply_at' => $opened->addMinutes(5),
        ]);

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Index::class)->html();

        preg_match('#<div[^>]*data-testid="sector-volume"[^>]*>#', $html, $volume);
        $this->assertNotEmpty($volume);
        $this->assertStringContainsString('max-w-[560px]', $volume[0]);
        $this->assertSame(1, preg_match_all('#data-testid="agent-chart"#', $html));
        $this->assertSame(1, preg_match_all('#data-testid="agent-dot"#', $html));
    }

    public function test_o_valor_usa_o_formato_da_tabela_e_um_segundo_acima_do_sla_aparece_como_acima(): void
    {
        $html = $this->chart([['name' => 'Ana', 'seconds' => 601]]);

        $this->assertMatchesRegularExpression('#data-testid="agent-value"[^>]*>10 min 1 s</span>#', $html);
        $this->assertStringContainsString('acima do SLA</span>', $html);
        $this->assertStringNotContainsString('10,0', $html);
    }

    public function test_rotulo_do_sla_perto_da_borda_esconde_o_extremo_que_colide(): void
    {
        // SLA de 1 min com mediana de 50 min: a marca fica a 2 %, sobre o "0".
        $html = $this->chart([['name' => 'Ana', 'seconds' => 3000]], 60);
        $this->assertMatchesRegularExpression('#data-testid="axis-sla"[^>]*class="[^"]*left-0#', $html);
        $this->assertStringNotContainsString('data-testid="axis-zero"', $html);

        $html = $this->chart([['name' => 'Ana', 'seconds' => 252]]);
        $this->assertStringContainsString('data-testid="axis-zero"', $html);
        $this->assertStringContainsString('data-testid="axis-max"', $html);
    }

    public function test_ponto_e_marca_ficam_dentro_da_trilha_nos_extremos(): void
    {
        $html = $this->chart([['name' => 'Ana', 'seconds' => 0]]);

        $this->assertMatchesRegularExpression('#data-testid="agent-dot"[^>]*left: clamp\(6px, 0%, calc\(100% - 6px\)\)#', $html);
    }

    public function test_nome_longo_trunca_com_o_nome_completo_no_title_e_na_tabela(): void
    {
        $name = str_repeat('Maria ', 10);
        $name = trim($name).'Z';
        $html = $this->chart([['name' => $name, 'seconds' => 252]]);

        $this->assertMatchesRegularExpression('#<span class="truncate[^"]*" title="'.preg_quote($name, '#').'">#', $html);
        $this->assertStringContainsString('<th scope="row">'.$name.'</th>', $html);
    }
}
