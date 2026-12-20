<?php

namespace Tests\Feature\Sla;

use App\Models\BusinessHour;
use App\Models\Holiday;
use App\Services\Inbox\BusinessHours;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BusinessSecondsTest extends TestCase
{
    use RefreshDatabase;

    /** Sexta 30/10/2026, sábado 31/10, domingo 01/11 e segunda 02/11, no horário de São Paulo. */
    private function sp(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, 'America/Sao_Paulo');
    }

    /** Segunda a sexta 8h-12h e 13h-18h; sábado 8h-12h; domingo fechado. */
    private function schedule(): void
    {
        foreach ([1, 2, 3, 4, 5] as $weekday) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '12:00']);
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '13:00', 'closes_at' => '18:00']);
        }

        BusinessHour::create(['weekday' => 6, 'opens_at' => '08:00', 'closes_at' => '12:00']);
    }

    /** O resultado no horário de São Paulo, para comparar sem pensar em UTC. */
    private function add(string $from, int $seconds): string
    {
        return (new BusinessHours)->addBusinessSeconds($this->sp($from), $seconds)->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i:s');
    }

    public function test_dentro_da_faixa_soma_direto(): void
    {
        $this->schedule();

        $this->assertSame('2026-10-30 10:20:00', $this->add('2026-10-30 10:00', 20 * 60));
    }

    public function test_atravessa_o_almoco_e_continua_as_13h(): void
    {
        $this->schedule();

        $this->assertSame('2026-10-30 13:10:00', $this->add('2026-10-30 11:50', 20 * 60));
    }

    public function test_atravessa_o_fechamento_e_continua_na_abertura_seguinte(): void
    {
        $this->schedule();

        // Sexta 17h50 + 20 min: 10 min até as 18h, o resto no sábado, que abre às 8h.
        $this->assertSame('2026-10-31 08:10:00', $this->add('2026-10-30 17:50', 20 * 60));
    }

    public function test_atravessa_o_fim_de_semana_ate_segunda(): void
    {
        $this->schedule();

        // Sábado 11h50 + 20 min: 10 min até o meio-dia; domingo fechado; segunda 8h10.
        $this->assertSame('2026-11-02 08:10:00', $this->add('2026-10-31 11:50', 20 * 60));
    }

    public function test_varias_faixas_e_dias_numa_conta_so(): void
    {
        $this->schedule();

        // Sexta 17h55 + 5 h: 5 min na sexta, 4 h no sábado (8h-12h), faltam 55 min: segunda 8h55.
        $this->assertSame('2026-11-02 08:55:00', $this->add('2026-10-30 17:55', 5 * 3600));
    }

    public function test_pula_feriado(): void
    {
        $this->schedule();
        Holiday::create(['date' => '2026-11-02', 'name' => 'Finados']);

        $this->assertSame('2026-11-03 08:10:00', $this->add('2026-10-31 11:50', 20 * 60));
    }

    public function test_zero_segundo_no_fechamento_exato_vence_na_proxima_abertura(): void
    {
        $this->schedule();

        $this->assertSame('2026-10-30 13:00:00', $this->add('2026-10-30 12:00', 0));
    }

    public function test_comeca_na_proxima_abertura_se_esta_fechado(): void
    {
        $this->schedule();

        // Terça 22h: a espera só começa a contar quarta às 8h.
        $this->assertSame('2026-10-28 08:10:00', $this->add('2026-10-27 22:00', 10 * 60));
    }

    public function test_fronteiras_exatas_de_abertura_e_de_fechamento(): void
    {
        $this->schedule();

        $this->assertSame('2026-10-30 09:00:00', $this->add('2026-10-30 08:00', 3600), 'a abertura é expediente');
        $this->assertSame('2026-10-30 13:10:00', $this->add('2026-10-30 12:00', 10 * 60), 'o fechamento não é: conta a partir das 13h');
        $this->assertSame('2026-10-31 08:10:00', $this->add('2026-10-30 18:00', 10 * 60));
        $this->assertSame('2026-10-30 18:00:00', $this->add('2026-10-30 17:00', 3600), 'esgotar a faixa exata vence no fechamento');
    }

    public function test_sem_faixa_cadastrada_soma_direto(): void
    {
        $this->assertSame('2026-10-31 23:10:00', $this->add('2026-10-31 23:00', 10 * 60));
    }

    public function test_devolve_no_fuso_do_banco(): void
    {
        $this->schedule();

        $result = (new BusinessHours)->addBusinessSeconds($this->sp('2026-10-30 10:00'), 20 * 60);

        $this->assertSame(config('app.timezone'), $result->getTimezone()->getName());
        $this->assertSame('2026-10-30 13:20:00', $result->format('Y-m-d H:i:s'), '10h20 de Brasília é 13h20 UTC');
    }

    private function between(string $from, string $to): int
    {
        return (new BusinessHours)->businessSecondsBetween($this->sp($from), $this->sp($to));
    }

    public function test_entre_dois_instantes_conta_so_o_expediente(): void
    {
        $this->schedule();
        BusinessHour::where('weekday', 6)->delete();

        $this->assertSame(7200, $this->between('2026-10-26 11:00', '2026-10-26 14:00'), 'segunda 11h a 14h: 1h + 1h, sem o almoço');
        $this->assertSame(7200, $this->between('2026-10-30 17:00', '2026-11-02 09:00'), 'sexta 17h a segunda 9h: 1h + 1h, sem sábado');
        $this->assertSame(0, $this->between('2026-11-01 10:00', '2026-11-01 11:00'), 'domingo fechado');
        $this->assertSame(0, $this->between('2026-10-31 10:00', '2026-10-31 11:00'), 'sábado sem faixa');
    }

    public function test_entre_dois_instantes_pula_feriado(): void
    {
        $this->schedule();
        BusinessHour::where('weekday', 6)->delete();
        Holiday::create(['date' => '2026-11-02', 'name' => 'Finados']);

        $this->assertSame(7200, $this->between('2026-10-30 17:00', '2026-11-03 09:00'), '1h na sexta e 1h na terça; a segunda fechou');
    }

    public function test_entre_dois_instantes_cruza_a_meia_noite_local_sem_cruzar_a_de_utc(): void
    {
        $this->schedule();

        // Segunda 23h30 BRT é 02h30 UTC de terça; terça 8h30 BRT é 11h30 UTC: o mesmo dia em UTC, dois dias em Brasília.
        $from = CarbonImmutable::parse('2026-10-27 02:30', 'UTC');
        $to = CarbonImmutable::parse('2026-10-27 11:30', 'UTC');

        $this->assertSame(1800, (new BusinessHours)->businessSecondsBetween($from, $to));
    }

    public function test_entre_dois_instantes_com_fim_antes_do_inicio_ou_igual_e_zero(): void
    {
        $this->schedule();

        $this->assertSame(0, $this->between('2026-11-02 10:00', '2026-10-30 10:00'));

        $this->assertSame(0, $this->between('2026-10-30 10:00', '2026-10-30 09:00'));
        $this->assertSame(0, $this->between('2026-10-30 10:00', '2026-10-30 10:00'));
    }

    public function test_entre_dois_instantes_sem_faixa_e_a_diferenca_simples(): void
    {
        $this->assertSame(3600, $this->between('2026-10-31 23:00', '2026-11-01 00:00'));
        $this->assertSame(0, $this->between('2026-11-01 00:00', '2026-10-31 23:00'));
        $this->assertSame(0, $this->between('2026-11-01 00:00', '2026-11-01 00:00'));
    }

    public function test_entre_dois_instantes_desfaz_o_add_business_seconds(): void
    {
        $this->schedule();
        Holiday::create(['date' => '2026-11-02', 'name' => 'Finados']);
        $hours = (new BusinessHours)->snapshot();

        foreach (['2026-10-27 22:00', '2026-10-30 11:50', '2026-10-30 17:55', '2026-10-31 11:50', '2026-11-01 10:00'] as $from) {
            foreach ([0, 60, 1200, 3 * 3600, 20 * 3600] as $seconds) {
                $this->assertSame($seconds, $hours->businessSecondsBetween($this->sp($from), $hours->addBusinessSeconds($this->sp($from), $seconds)), "$from + $seconds s");
            }
        }
    }

    public function test_entre_dois_instantes_longos_passam_dos_60_dias(): void
    {
        $this->schedule();

        // 70 dias a partir de segunda 26/10 08h: 10 semanas fechadas, cada uma com 5 x 9 h + 4 h no sábado = 49 h.
        $this->assertSame(10 * 49 * 3600, $this->between('2026-10-26 08:00', '2027-01-04 08:00'));
    }

    /** @return array<string, array{string, string}> instante, rótulo visto de sexta 30/10/2026 10h */
    public static function whenLabelScenarios(): array
    {
        return [
            'hoje' => ['2026-10-30 10:20', 'hoje às 10h20'],
            'amanhã' => ['2026-10-31 08:10', 'amanhã às 8h10'],
            'dia da semana' => ['2026-11-02 08:30', 'segunda-feira às 8h30'],
            '6 dias sem data' => ['2026-11-05 08:00', 'quinta-feira às 8h'],
            '7 dias com data' => ['2026-11-06 08:00', 'sexta-feira, 6/11, às 8h'],
            'virada de ano com minutos' => ['2027-01-05 08:30', 'terça-feira, 5/1, às 8h30'],
            'vencido há 8 dias com data' => ['2026-10-22 08:00', 'quinta-feira, 22/10, às 8h'],
        ];
    }

    #[DataProvider('whenLabelScenarios')]
    public function test_when_label_hoje_amanha_dia_da_semana_e_data(string $at, string $expected): void
    {
        $this->assertSame($expected, (new BusinessHours)->whenLabel($this->sp($at), $this->sp('2026-10-30 10:00')));
    }
}
