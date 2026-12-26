<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Settings\BusinessHoursPage;
use App\Models\BusinessHour;
use App\Models\User;
use App\Settings\CompanySettings;
use App\Settings\SettingStore;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_keys;
use function range;
use function str_repeat;
use function substr;

class BusinessHoursPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_abre_a_tela_com_as_faixas_gravadas(): void
    {
        BusinessHour::create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        BusinessHour::create(['weekday' => 1, 'opens_at' => '13:00', 'closes_at' => '18:00']);

        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->assertSet('days.1.0.opens', '08:00')
            ->assertSet('days.1.1.closes', '18:00');
    }

    public function test_salva_varias_faixas_no_mesmo_dia_e_substitui_as_antigas(): void
    {
        BusinessHour::create(['weekday' => 3, 'opens_at' => '07:00', 'closes_at' => '09:00']);

        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('days', [
                1 => [['opens' => '08:00', 'closes' => '12:00'], ['opens' => '13:00', 'closes' => '18:00']],
                6 => [['opens' => '08:00', 'closes' => '12:00']],
            ])
            ->call('saveHours')
            ->assertHasNoErrors();

        $this->assertSame(3, BusinessHour::query()->count());
        $this->assertSame(0, BusinessHour::query()->where('weekday', 3)->count());
        $this->assertSame(2, BusinessHour::query()->where('weekday', 1)->count());
    }

    /** @return array<string, array{array<int, list<array{opens: string, closes: string}>>}> */
    public static function faixasInvalidas(): array
    {
        return [
            'sobreposta' => [[1 => [['opens' => '08:00', 'closes' => '12:00'], ['opens' => '11:00', 'closes' => '14:00']]]],
            'invertida' => [[1 => [['opens' => '18:00', 'closes' => '08:00']]]],
            'igual' => [[1 => [['opens' => '08:00', 'closes' => '08:00']]]],
            'hora invalida' => [[1 => [['opens' => '8h', 'closes' => '12:00']]]],
        ];
    }

    /**
     * @param  array<int, list<array{opens: string, closes: string}>>  $days
     */
    #[DataProvider('faixasInvalidas')]
    public function test_recusa_faixa_invalida_e_nao_grava_nada(array $days): void
    {
        BusinessHour::create(['weekday' => 2, 'opens_at' => '08:00', 'closes_at' => '12:00']);

        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('days', $days)
            ->call('saveHours')
            ->assertHasErrors();

        $this->assertSame(1, BusinessHour::query()->count());
    }

    private function diaComAlmoco(int $weekday = 1): void
    {
        BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        BusinessHour::create(['weekday' => $weekday, 'opens_at' => '13:00', 'closes_at' => '18:00']);
    }

    /** @return list<array{int, string, string}> */
    private function faixas(): array
    {
        return BusinessHour::query()->orderBy('weekday')->orderBy('opens_at')->get()
            ->map(fn (BusinessHour $h): array => [$h->weekday, substr($h->opens_at, 0, 5), substr($h->closes_at, 0, 5)])->all();
    }

    public function test_dia_desligado_grava_o_mesmo_que_dia_sem_faixa_e_os_outros_ficam(): void
    {
        $this->diaComAlmoco(1);
        BusinessHour::create(['weekday' => 2, 'opens_at' => '09:00', 'closes_at' => '17:00']);

        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->call('setDayOpen', 1, false)
            ->call('saveHours')
            ->assertHasNoErrors();

        $this->assertSame([[2, '09:00', '17:00']], $this->faixas());
    }

    public function test_desligar_e_religar_o_dia_preserva_as_duas_faixas_do_almoco(): void
    {
        $this->diaComAlmoco(1);

        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->call('setDayOpen', 1, false)
            ->call('setDayOpen', 1, true)
            ->call('saveHours')
            ->assertHasNoErrors();

        $this->assertSame([[1, '08:00', '12:00'], [1, '13:00', '18:00']], $this->faixas());
    }

    public function test_ligar_um_dia_fechado_cria_uma_faixa_e_grava(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->call('setDayOpen', 3, true)
            ->assertSet('days.3.0.opens', '08:00')
            ->call('saveHours')
            ->assertHasNoErrors();

        $this->assertSame([[3, '08:00', '18:00']], $this->faixas());
    }

    public function test_faixa_invalida_de_dia_desligado_nao_trava_o_salvar(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('days', [1 => [['opens' => '18:00', 'closes' => '08:00']]])
            ->call('setDayOpen', 1, false)
            ->call('saveHours')
            ->assertHasNoErrors();

        $this->assertSame([], $this->faixas());
    }

    /** @return array<string, array{int, string}> */
    public static function slasDaPrevia(): array
    {
        return ['10 minutos' => [10, 'Âmbar a partir de 8 min'], '1 minuto' => [1, 'Âmbar a partir de 48 s'], '7 minutos' => [7, 'Âmbar a partir de 5 min 36 s']];
    }

    #[DataProvider('slasDaPrevia')]
    public function test_previa_do_sla_mostra_o_ambar_em_80_por_cento_do_digitado(int $minutes, string $expected): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('slaMinutes', $minutes)
            ->assertSee($expected)
            ->assertSee("vermelho depois de {$minutes} min");
    }

    public function test_previa_do_sla_some_quando_o_campo_nao_e_um_prazo_valido(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('slaMinutes', 'abc')
            ->assertDontSee('Âmbar a partir de');
    }

    public function test_adiciona_e_remove_faixa_na_tela_com_limite_de_quatro(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class);

        foreach (range(1, 6) as $ignored) {
            $component->call('addWindow', 2);
        }

        $this->assertCount(4, $component->get('days')[2]);
        $this->assertSame(['opens' => '08:00', 'closes' => '12:00'], $component->get('days')[2][0]);

        $component->call('removeWindow', 2, 0);
        $this->assertSame([0, 1, 2], array_keys($component->get('days')[2]));
    }

    public function test_tirar_a_ultima_faixa_desliga_o_dia_e_dia_fora_da_semana_e_ignorado(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->call('addWindow', 2)
            ->assertSet('open.2', true);

        $component->call('removeWindow', 2, 0)->assertSet('open.2', false);
        $this->assertArrayNotHasKey(2, $component->get('days'), 'o dia sem faixa sai da lista');

        $component->call('setDayOpen', 9, true)->call('addWindow', 9);
        $this->assertArrayNotHasKey(9, $component->get('open'));
        $this->assertArrayNotHasKey(9, $component->get('days'));
    }

    public function test_dia_da_semana_inventado_e_recusado_ao_salvar_e_nada_e_gravado(): void
    {
        BusinessHour::create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);

        $page = Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('days', [0 => [['opens' => '13:00', 'closes' => '14:00']], 9 => [['opens' => '08:00', 'closes' => '12:00']]])
            ->call('saveHours')
            ->assertHasErrors('days.9');

        $this->assertSame('Dia da semana inválido.', $page->errors()->first('days.9'));
        $this->assertSame([1], BusinessHour::query()->pluck('weekday')->all());
    }

    public function test_salva_liga_desliga_e_texto_e_mostra_a_previa_preenchida(): void
    {
        BusinessHour::create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '18:00']);

        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('afterHoursEnabled', false)
            ->set('afterHoursMessage', 'Fechado. Atendemos {{horario}}.')
            ->call('saveMessage')
            ->assertHasNoErrors();

        $this->assertFalse(SettingStore::get('after_hours_enabled'));
        $this->assertSame('Fechado. Atendemos {{horario}}.', SettingStore::get('after_hours_message'));
        Livewire::test(BusinessHoursPage::class)->assertSet('afterHoursMessage', 'Fechado. Atendemos {{horario}}.');
    }

    public function test_texto_em_branco_volta_ao_padrao_e_passa_de_mil_caracteres_e_recusado(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('afterHoursMessage', str_repeat('a', 1001))
            ->call('saveMessage')
            ->assertHasErrors('afterHoursMessage')
            ->assertSee('O texto passa de 1000 caracteres.');

        $component->set('afterHoursMessage', '   ')->call('saveMessage')->assertHasNoErrors();

        $this->assertNull(SettingStore::get('after_hours_message'));
    }

    public function test_admin_salva_o_sla_sem_mexer_na_assinatura(): void
    {
        CompanySettings::save(['name' => 'Acme', 'signatureEnabled' => false, 'signatureTemplate' => 'x', 'signaturePosition' => 'fim']);

        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)->set('slaMinutes', 15)->call('saveSla')->assertHasNoErrors();

        $this->assertSame(15, CompanySettings::slaMinutes());
        $this->assertSame('Acme', CompanySettings::name());
        $this->assertFalse(CompanySettings::signatureEnabled());
        $this->assertSame('fim', CompanySettings::signaturePosition());
    }

    public function test_a_tela_abre_com_o_sla_salvo(): void
    {
        CompanySettings::save(['slaMinutes' => 20]);

        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)->assertSet('slaMinutes', 20);
    }

    /** @return array<string, array{int}> */
    public static function slasInvalidos(): array
    {
        return ['zero' => [0], 'enorme' => [1441]];
    }

    #[DataProvider('slasInvalidos')]
    public function test_sla_fora_de_1_a_1440_e_recusado(int $minutes): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)->set('slaMinutes', $minutes)->call('saveSla')->assertHasErrors(['slaMinutes']);
    }

    public function test_admin_salva_a_meta_e_a_tela_reabre_com_ela(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)->set('slaTargetPercent', 85)->call('saveSla')->assertHasNoErrors();

        $this->assertSame(85, CompanySettings::slaTargetPercent());
        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)->assertSet('slaTargetPercent', 85);
    }

    /** @return array<string, array{int}> */
    public static function metasInvalidas(): array
    {
        return ['zero' => [0], 'acima' => [101]];
    }

    #[DataProvider('metasInvalidas')]
    public function test_meta_fora_de_1_a_100_e_recusada(int $target): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)->set('slaTargetPercent', $target)->call('saveSla')
            ->assertHasErrors(['slaTargetPercent'])->assertSee('A meta vai de 1 a 100%.');
    }

    public function test_so_admin_salva_o_horario_e_o_texto_automatico(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $page = new BusinessHoursPage;
        $page->days = [1 => [['opens' => '08:00', 'closes' => '12:00']]];
        $page->afterHoursMessage = 'Voltamos amanhã.';

        foreach (['saveHours', 'saveMessage'] as $action) {
            try {
                $page->{$action}();
                $this->fail('O supervisor não deveria salvar.');
            } catch (AuthorizationException) {
                $this->assertSame(0, BusinessHour::query()->count());
                $this->assertNull(SettingStore::get('after_hours_message'));
            }
        }
    }

    public function test_so_admin_salva_o_sla(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        try {
            $page = new BusinessHoursPage;
            $page->slaTargetPercent = 50;
            $page->saveSla();
            $this->fail('O supervisor não deveria salvar.');
        } catch (AuthorizationException) {
            $this->assertSame(90, CompanySettings::slaTargetPercent());
        }
    }

    /** @return array<string, array{string, string}> */
    public static function camposQueNaoSaoNumero(): array
    {
        return ['minutos vazio' => ['slaMinutes', ''], 'minutos texto' => ['slaMinutes', 'abc'], 'meta vazia' => ['slaTargetPercent', ''], 'meta texto' => ['slaTargetPercent', 'abc']];
    }

    #[DataProvider('camposQueNaoSaoNumero')]
    public function test_campo_vazio_ou_texto_mostra_a_mensagem_e_nao_quebra(string $field, string $value): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)->set($field, $value)->call('saveSla')
            ->assertHasErrors([$field])->assertSee($field === 'slaMinutes' ? 'O SLA vai de 1 a 1440 minutos.' : 'A meta vai de 1 a 100%.');
    }

    public function test_abre_com_os_dias_ligados_e_a_resposta_automatica_ligada_por_padrao(): void
    {
        $this->diaComAlmoco(1);

        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->assertSet('open', [1 => true])
            ->assertSet('afterHoursEnabled', true);

        SettingStore::put('after_hours_enabled', false, 'boolean');
        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)->assertSet('afterHoursEnabled', false);
    }

    public function test_salvar_tira_os_erros_da_tentativa_anterior(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('days', [1 => [['opens' => '18:00', 'closes' => '08:00']]])
            ->call('saveHours')
            ->assertHasErrors('days.1');

        $component->set('days', [1 => [['opens' => '08:00', 'closes' => '18:00']]])
            ->call('saveHours')
            ->assertHasNoErrors();
    }

    /** @return array<string, array{array<int, mixed>, string, string}> */
    public static function diasMalFormados(): array
    {
        $janela = ['opens' => '08:00', 'closes' => '09:00'];

        return [
            'horário vazio' => [[1 => [['opens' => '', 'closes' => '12:00']]], 'days.1.0.opens', 'Use horários no formato HH:MM.'],
            'cinco faixas no dia' => [[1 => [$janela, $janela, $janela, $janela, $janela]], 'days.1', 'No máximo 4 faixas por dia.'],
        ];
    }

    /** @param array<int, mixed> $days */
    #[DataProvider('diasMalFormados')]
    public function test_dia_ou_faixa_mal_formados_dao_o_erro_do_campo_e_nao_gravam(array $days, string $field, string $message): void
    {
        $this->diaComAlmoco(2);

        $page = Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('days', $days)
            ->call('saveHours')
            ->assertHasErrors($field);

        $this->assertSame($message, $page->errors()->first($field));

        $this->assertSame([[2, '08:00', '12:00'], [2, '13:00', '18:00']], $this->faixas());
    }

    public function test_quatro_faixas_no_dia_gravam_e_faixas_coladas_ou_fora_de_ordem_tambem(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('days', [
                1 => [['opens' => '06:00', 'closes' => '07:00'], ['opens' => '08:00', 'closes' => '09:00'], ['opens' => '10:00', 'closes' => '11:00'], ['opens' => '12:00', 'closes' => '13:00']],
                2 => [['opens' => '13:00', 'closes' => '18:00'], ['opens' => '08:00', 'closes' => '12:00'], ['opens' => '12:00', 'closes' => '12:30']],
            ])
            ->call('saveHours')
            ->assertHasNoErrors();

        $this->assertCount(7, $this->faixas());
        $this->assertSame([2, '08:00', '12:00'], $this->faixas()[4]);
    }

    public function test_salvar_mostra_o_aviso_de_cada_bloco(): void
    {
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class);

        $page->call('saveHours')->assertSee('Horário salvo.');
        $page->set('slaMinutes', 15)->call('saveSla')->assertSee('Prazo de primeira resposta salvo.');
        $page->call('saveMessage')->assertSee('Resposta automática salva.');
    }

    /** @return array<string, array{list<array{int, string, string}>, array<int, list<array{opens: string, closes: string}>>}> */
    public static function mudancasDeFaixa(): array
    {
        return [
            'só o dia' => [[[1, '08:00', '12:00']], [2 => [['opens' => '08:00', 'closes' => '12:00']]]],
            'abre em outro minuto' => [[[1, '08:00', '12:00']], [1 => [['opens' => '08:05', 'closes' => '12:00']]]],
            'fecha em outro minuto' => [[[1, '08:00', '12:00']], [1 => [['opens' => '08:00', 'closes' => '12:05']]]],
        ];
    }

    /**
     * @param  list<array{int, string, string}>  $banco
     * @param  array<int, list<array{opens: string, closes: string}>>  $days
     */
    #[DataProvider('mudancasDeFaixa')]
    public function test_qualquer_diferenca_nas_faixas_e_gravada(array $banco, array $days): void
    {
        foreach ($banco as [$weekday, $opens, $closes]) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => $opens, 'closes_at' => $closes]);
        }

        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)
            ->set('days', $days)
            ->call('saveHours')
            ->assertHasNoErrors();

        $esperado = [];
        foreach ($days as $weekday => $windows) {
            foreach ($windows as $window) {
                $esperado[] = [$weekday, $window['opens'], $window['closes']];
            }
        }

        $this->assertSame($esperado, $this->faixas());
    }

    public function test_salvar_sem_mudar_nada_nao_regrava_mesmo_com_o_banco_em_outra_ordem(): void
    {
        BusinessHour::create(['weekday' => 2, 'opens_at' => '09:00', 'closes_at' => '17:00']);
        BusinessHour::create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $ids = BusinessHour::query()->orderBy('id')->pluck('id')->all();

        Livewire::actingAs(User::factory()->admin()->create())->test(BusinessHoursPage::class)->call('saveHours')->assertHasNoErrors();

        $this->assertSame($ids, BusinessHour::query()->orderBy('id')->pluck('id')->all());
    }
}
