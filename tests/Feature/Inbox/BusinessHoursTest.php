<?php

namespace Tests\Feature\Inbox;

use App\Models\BusinessHour;
use App\Models\Holiday;
use App\Services\Inbox\BusinessHours;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BusinessHoursTest extends TestCase
{
    use RefreshDatabase;

    private const KIND_MIGRATION = 'database/migrations/2026_11_26_000002_add_kind_and_closes_to_holidays.php';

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

    private function hours(): BusinessHours
    {
        return new BusinessHours;
    }

    public function test_sem_nenhuma_faixa_esta_sempre_aberto_e_nao_ha_proxima_abertura(): void
    {
        $this->assertTrue($this->hours()->isOpen($this->sp('2026-10-31 23:00')));
        $this->assertNull($this->hours()->nextOpening($this->sp('2026-10-31 23:00')));
        $this->assertSame('', $this->hours()->nextOpeningLabel($this->sp('2026-10-31 23:00')));
        $this->assertSame('', $this->hours()->summary());
    }

    public function test_aberto_dentro_da_faixa_e_fechado_na_pausa_e_fora(): void
    {
        $this->schedule();

        $this->assertTrue($this->hours()->isOpen($this->sp('2026-10-30 10:00')));
        $this->assertFalse($this->hours()->isOpen($this->sp('2026-10-30 12:30')));
        $this->assertTrue($this->hours()->isOpen($this->sp('2026-10-30 15:00')));
        $this->assertFalse($this->hours()->isOpen($this->sp('2026-10-30 19:00')));
        $this->assertFalse($this->hours()->isOpen($this->sp('2026-11-01 10:00')));
    }

    public function test_abre_no_minuto_exato_e_fecha_no_minuto_exato(): void
    {
        $this->schedule();

        $this->assertTrue($this->hours()->isOpen($this->sp('2026-10-30 08:00:00')));
        $this->assertFalse($this->hours()->isOpen($this->sp('2026-10-30 12:00:00')));
        $this->assertTrue($this->hours()->isOpen($this->sp('2026-10-30 13:00:00')));
        $this->assertFalse($this->hours()->isOpen($this->sp('2026-10-30 18:00:00')));
    }

    public function test_feriado_fecha_o_dia_todo_mesmo_dentro_da_faixa(): void
    {
        $this->schedule();
        Holiday::create(['date' => '2026-10-30', 'name' => 'Feriado de teste']);

        $this->assertFalse($this->hours()->isOpen($this->sp('2026-10-30 10:00')));
        $this->assertTrue($this->hours()->isOpen($this->sp('2026-11-02 10:00')));
    }

    public function test_compara_no_fuso_de_exibicao_e_nao_em_utc(): void
    {
        $this->schedule();

        // 23:30 UTC de sexta ainda é 20:30 em São Paulo (fechado); 11:00 UTC são 08:00 (aberto).
        $this->assertFalse($this->hours()->isOpen(CarbonImmutable::parse('2026-10-30 23:30:00', 'UTC')));
        $this->assertTrue($this->hours()->isOpen(CarbonImmutable::parse('2026-10-30 11:00:00', 'UTC')));
    }

    public function test_proxima_abertura_hoje_amanha_e_dia_da_semana(): void
    {
        $this->schedule();

        $this->assertSame('2026-10-30 13:00', $this->hours()->nextOpening($this->sp('2026-10-30 12:30'))?->format('Y-m-d H:i'));
        $this->assertSame('hoje às 13h', $this->hours()->nextOpeningLabel($this->sp('2026-10-30 12:30')));

        $this->assertSame('2026-10-31 08:00', $this->hours()->nextOpening($this->sp('2026-10-30 19:00'))?->format('Y-m-d H:i'));
        $this->assertSame('amanhã às 8h', $this->hours()->nextOpeningLabel($this->sp('2026-10-30 19:00')));

        $this->assertSame('2026-11-02 08:00', $this->hours()->nextOpening($this->sp('2026-10-31 13:00'))?->format('Y-m-d H:i'));
        $this->assertSame('segunda-feira às 8h', $this->hours()->nextOpeningLabel($this->sp('2026-10-31 13:00')));
    }

    public function test_proxima_abertura_pula_feriado_e_mostra_minutos(): void
    {
        $this->schedule();
        Holiday::create(['date' => '2026-10-31', 'name' => 'Sábado fechado']);
        BusinessHour::query()->where('weekday', 1)->where('opens_at', '08:00')->update(['opens_at' => '08:30']);

        $this->assertSame('2026-11-02 08:30', $this->hours()->nextOpening($this->sp('2026-10-30 19:00'))?->format('Y-m-d H:i'));
        $this->assertSame('segunda-feira às 8h30', $this->hours()->nextOpeningLabel($this->sp('2026-10-30 19:00')));
    }

    /** @return array<string, array{string, string, string}> primeiro e último dia fechado, rótulo esperado */
    public static function recessoScenarios(): array
    {
        return [
            'recesso até 04/01' => ['2026-12-15', '2027-01-04', 'terça-feira, 5/1, às 8h'],
            'fechado por 77 dias, além dos 60' => ['2026-12-15', '2027-02-28', 'segunda-feira, 1/3, às 8h'],
        ];
    }

    #[DataProvider('recessoScenarios')]
    public function test_proxima_abertura_depois_de_recesso_longo_mostra_dia_e_mes(string $from, string $to, string $expected): void
    {
        $this->schedule();

        for ($day = CarbonImmutable::parse($from); $day->lte(CarbonImmutable::parse($to)); $day = $day->addDay()) {
            Holiday::create(['date' => $day->toDateString(), 'name' => 'Recesso']);
        }

        $this->assertSame($expected, $this->hours()->nextOpeningLabel($this->sp('2026-12-14 20:00')));
    }

    public function test_calendario_fechado_alem_da_busca_nao_tem_proxima_abertura_e_a_soma_nao_sai_do_lugar(): void
    {
        $this->schedule();
        $from = $this->sp('2026-12-14 20:00');

        for ($day = $from->startOfDay(), $i = 0; $i < 370; $day = $day->addDay(), $i++) {
            Holiday::create(['date' => $day->toDateString(), 'name' => 'Recesso']);
        }

        $this->assertNull($this->hours()->nextOpening($from));
        $this->assertSame('', $this->hours()->nextOpeningLabel($from));
        $this->assertTrue($this->hours()->addBusinessSeconds($from, 3600)->equalTo($from), 'nenhuma faixa vista: a conta fica onde começou');
    }

    /** O 366º dia à frente (o último da busca) ainda conta; um dia a mais não. */
    public function test_busca_alcanca_o_366_dia_a_frente_e_nao_o_367(): void
    {
        $this->schedule();
        $from = $this->sp('2026-12-14 20:00');
        $rows = [];

        for ($day = $from->startOfDay(), $i = 0; $i < 366; $day = $day->addDay(), $i++) {
            $rows[] = ['date' => $day->toDateString(), 'name' => 'Recesso', 'kind' => 'manual', 'closes' => true, 'created_at' => now(), 'updated_at' => now()];
        }

        DB::table('holidays')->insert($rows);

        // O 367º dia seria 2027-12-16; o 366º, 2027-12-15 (quarta), é o primeiro aberto.
        $this->assertSame('2027-12-15 08:00', $this->hours()->nextOpening($from)?->format('Y-m-d H:i'));
        $this->assertSame('2027-12-15 09:00', $this->hours()->addBusinessSeconds($from, 3600)->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'));

        Holiday::create(['date' => '2027-12-15', 'name' => 'Fecha também no 366º dia']);

        $this->assertNull($this->hours()->nextOpening($from));
        $this->assertTrue($this->hours()->addBusinessSeconds($from, 3600)->equalTo($from));
    }

    public function test_snapshot_congela_a_copia_e_deixa_o_original_lendo_o_banco(): void
    {
        $this->schedule();
        $original = $this->hours();
        $copia = $original->snapshot();

        BusinessHour::query()->delete();

        $this->assertTrue($original->isOpen($this->sp('2026-10-30 22:00')), 'sem faixa no banco o original conta como aberto');
        $this->assertFalse($copia->isOpen($this->sp('2026-10-30 22:00')), 'a cópia guardou as faixas lidas');
    }

    public function test_resumo_dia_sem_faixa_interrompe_o_trecho_mesmo_com_horario_igual(): void
    {
        foreach ([1, 2, 4, 5] as $weekday) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => '17:00']);
        }

        $this->assertSame('segunda e terça, das 9h às 17h; quinta e sexta, das 9h às 17h', $this->hours()->summary());
    }

    public function test_resumo_dias_vizinhos_com_horarios_diferentes_ficam_separados(): void
    {
        BusinessHour::create(['weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '17:00']);
        BusinessHour::create(['weekday' => 2, 'opens_at' => '09:00', 'closes_at' => '17:00']);
        BusinessHour::create(['weekday' => 3, 'opens_at' => '10:00', 'closes_at' => '17:00']);

        $this->assertSame('segunda e terça, das 9h às 17h; quarta, das 10h às 17h', $this->hours()->summary());
    }

    public function test_resumo_agrupa_dias_iguais(): void
    {
        $this->schedule();

        $this->assertSame('de segunda a sexta, das 8h às 12h e das 13h às 18h; sábado, das 8h às 12h', $this->hours()->summary());
    }

    public function test_resumo_de_dois_dias_e_de_dia_isolado(): void
    {
        BusinessHour::create(['weekday' => 2, 'opens_at' => '09:00', 'closes_at' => '17:30']);
        BusinessHour::create(['weekday' => 3, 'opens_at' => '09:00', 'closes_at' => '17:30']);
        BusinessHour::create(['weekday' => 5, 'opens_at' => '09:00', 'closes_at' => '12:00']);

        $this->assertSame('terça e quarta, das 9h às 17h30; sexta, das 9h às 12h', $this->hours()->summary());
    }

    public function test_feriado_que_a_empresa_nao_fecha_nao_fecha_o_atendimento(): void
    {
        $this->schedule();
        Holiday::create(['date' => '2027-01-20', 'name' => 'Facultativo', 'closes' => false]);

        $this->assertTrue($this->hours()->isOpen($this->sp('2027-01-20 10:00')));
    }

    public function test_feriado_que_a_empresa_fecha_fecha_o_atendimento(): void
    {
        $this->schedule();
        Holiday::create(['date' => '2027-01-20', 'name' => 'Feriado', 'closes' => true]);

        $this->assertFalse($this->hours()->isOpen($this->sp('2027-01-20 10:00')));
    }

    public function test_desligar_o_feriado_reabre_o_dia_no_proximo_horario_e_no_prazo_de_expediente(): void
    {
        $this->schedule();
        Holiday::create(['date' => '2027-01-20', 'name' => 'Facultativo', 'closes' => false]);

        $this->assertSame(
            $this->sp('2027-01-20 08:00')->timestamp,
            $this->hours()->nextOpening($this->sp('2027-01-19 19:00'))?->timestamp,
        );
        $this->assertSame(
            $this->sp('2027-01-20 09:00')->timestamp,
            $this->hours()->addBusinessSeconds($this->sp('2027-01-19 17:00'), 7200)->timestamp,
        );
    }

    public function test_feriado_existente_vira_manual_e_fecha(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::KIND_MIGRATION]);
        DB::table('holidays')->insert(['date' => '2027-01-20', 'name' => 'Antigo', 'created_at' => now(), 'updated_at' => now()]);

        Artisan::call('migrate', ['--path' => self::KIND_MIGRATION]);

        $holiday = DB::table('holidays')->where('date', '2027-01-20')->first();
        $this->assertSame('manual', $holiday?->kind);
        $this->assertTrue((bool) $holiday->closes);
    }
}
