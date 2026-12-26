<?php

namespace Tests\Feature\Holidays;

use App\Actions\Holidays\ImportHolidays;
use App\Enums\HolidayKind;
use App\Models\Holiday;
use App\Services\Holidays\HolidayImportRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportHolidaysTest extends TestCase
{
    use RefreshDatabase;

    public function test_grava_so_as_linhas_boas_e_novas_e_facultativo_nao_fecha(): void
    {
        $rows = [
            new HolidayImportRow(null, 'Ruim', null, 'Data inválida.', false),
            new HolidayImportRow('2027-03-01', 'Já existe', HolidayKind::NACIONAL, null, true),
            new HolidayImportRow(null, 'Sem data', HolidayKind::NACIONAL, null, false),
            new HolidayImportRow('2027-05-01', 'Sem tipo', null, null, false),
            new HolidayImportRow('2027-01-01', 'Ano Novo', HolidayKind::NACIONAL, null, false),
            new HolidayImportRow('2027-02-10', 'Quarta de Cinzas', HolidayKind::FACULTATIVO, null, false),
        ];

        $saved = (new ImportHolidays)($rows);

        $this->assertSame(2, $saved);
        $this->assertSame(2, Holiday::query()->count());
        $this->assertTrue(Holiday::query()->whereDate('date', '2027-01-01')->firstOrFail()->closes);
        $cinzas = Holiday::query()->whereDate('date', '2027-02-10')->firstOrFail();
        $this->assertFalse($cinzas->closes);
        $this->assertSame(HolidayKind::FACULTATIVO, $cinzas->kind);
    }

    public function test_data_cadastrada_entre_a_previa_e_a_gravacao_e_pulada(): void
    {
        Holiday::query()->create(['date' => '2027-01-01', 'name' => 'Cadastrado à mão', 'kind' => HolidayKind::MANUAL, 'closes' => true]);
        $trabalho = new HolidayImportRow('2027-05-01', 'Dia do Trabalho', HolidayKind::NACIONAL, null, false);

        // A data repetida no próprio arquivo também entra uma vez só.
        $saved = (new ImportHolidays)([new HolidayImportRow('2027-01-01', 'Ano Novo', HolidayKind::NACIONAL, null, false), $trabalho, $trabalho]);

        $this->assertSame(1, $saved);
        $this->assertSame(['Cadastrado à mão', 'Dia do Trabalho'], Holiday::query()->orderBy('date')->pluck('name')->all());
    }
}
