<?php

namespace Tests\Feature\Livewire;

use App\Enums\UserRole;
use App\Livewire\Settings\BusinessHoursPage;
use App\Models\BusinessHour;
use App\Models\Setting;
use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BusinessHoursPageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::ADMIN]);
    }

    /** @return array<string, array{UserRole}> */
    public static function papeisSemAcesso(): array
    {
        return ['supervisor' => [UserRole::SUPERVISOR], 'atendente' => [UserRole::ATENDENTE]];
    }

    #[DataProvider('papeisSemAcesso')]
    public function test_so_admin_entra(UserRole $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))->get('/configuracoes/horario')->assertForbidden();
    }

    public function test_admin_abre_a_tela_com_as_faixas_gravadas(): void
    {
        BusinessHour::create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        BusinessHour::create(['weekday' => 1, 'opens_at' => '13:00', 'closes_at' => '18:00']);

        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)
            ->assertSet('days.1.0.opens', '08:00')
            ->assertSet('days.1.1.closes', '18:00');
    }

    public function test_salva_varias_faixas_no_mesmo_dia_e_substitui_as_antigas(): void
    {
        BusinessHour::create(['weekday' => 3, 'opens_at' => '07:00', 'closes_at' => '09:00']);

        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)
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
            'mais de quatro' => [[1 => [
                ['opens' => '06:00', 'closes' => '07:00'], ['opens' => '08:00', 'closes' => '09:00'],
                ['opens' => '10:00', 'closes' => '11:00'], ['opens' => '12:00', 'closes' => '13:00'],
                ['opens' => '14:00', 'closes' => '15:00'],
            ]]],
        ];
    }

    /**
     * @param  array<int, list<array{opens: string, closes: string}>>  $days
     */
    #[DataProvider('faixasInvalidas')]
    public function test_recusa_faixa_invalida_e_nao_grava_nada(array $days): void
    {
        BusinessHour::create(['weekday' => 2, 'opens_at' => '08:00', 'closes_at' => '12:00']);

        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)
            ->set('days', $days)
            ->call('saveHours')
            ->assertHasErrors();

        $this->assertSame(1, BusinessHour::query()->count());
    }

    public function test_adiciona_e_remove_faixa_na_tela_com_limite_de_quatro(): void
    {
        $component = Livewire::actingAs($this->admin())->test(BusinessHoursPage::class);

        foreach (range(1, 6) as $ignored) {
            $component->call('addWindow', 2);
        }

        $this->assertCount(4, $component->get('days')[2]);

        $component->call('removeWindow', 2, 0);
        $this->assertCount(3, $component->get('days')[2]);
    }

    public function test_salva_liga_desliga_e_texto_e_mostra_a_previa_preenchida(): void
    {
        BusinessHour::create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '18:00']);

        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)
            ->assertSee('segunda, das 8h às 18h')
            ->set('afterHoursEnabled', false)
            ->set('afterHoursMessage', 'Fechado. Atendemos {{horario}}.')
            ->call('saveMessage')
            ->assertHasNoErrors()
            ->assertSee('Fechado. Atendemos segunda, das 8h às 18h.');

        $this->assertFalse(Setting::get('after_hours_enabled'));
        $this->assertSame('Fechado. Atendemos {{horario}}.', Setting::get('after_hours_message'));
    }

    public function test_texto_em_branco_volta_ao_padrao_e_passa_de_mil_caracteres_e_recusado(): void
    {
        $component = Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)
            ->set('afterHoursMessage', str_repeat('a', 1001))
            ->call('saveMessage')
            ->assertHasErrors('afterHoursMessage');

        $component->set('afterHoursMessage', '   ')->call('saveMessage')->assertHasNoErrors();

        $this->assertNull(Setting::get('after_hours_message'));
    }

    public function test_admin_salva_o_sla_sem_mexer_na_assinatura(): void
    {
        CompanySettings::save(['name' => 'Acme', 'signatureEnabled' => false, 'signatureTemplate' => 'x', 'signaturePosition' => 'fim']);

        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)->set('slaMinutes', 15)->call('saveSla')->assertHasNoErrors();

        $this->assertSame(15, CompanySettings::slaMinutes());
        $this->assertSame('Acme', CompanySettings::name());
        $this->assertFalse(CompanySettings::signatureEnabled());
        $this->assertSame('fim', CompanySettings::signaturePosition());
    }

    public function test_a_tela_abre_com_o_sla_salvo(): void
    {
        CompanySettings::save(['slaMinutes' => 20]);

        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)->assertSet('slaMinutes', 20);
    }

    /** @return array<string, array{int}> */
    public static function slasInvalidos(): array
    {
        return ['zero' => [0], 'enorme' => [1441]];
    }

    #[DataProvider('slasInvalidos')]
    public function test_sla_fora_de_1_a_1440_e_recusado(int $minutes): void
    {
        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)->set('slaMinutes', $minutes)->call('saveSla')->assertHasErrors(['slaMinutes']);
    }

    public function test_meta_de_sla_padrao_e_90(): void
    {
        $this->assertSame(90, CompanySettings::slaTargetPercent());
        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)->assertSet('slaTargetPercent', 90);
    }

    public function test_admin_salva_a_meta_e_a_tela_reabre_com_ela(): void
    {
        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)->set('slaTargetPercent', 85)->call('saveSla')->assertHasNoErrors();

        $this->assertSame(85, CompanySettings::slaTargetPercent());
        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)->assertSet('slaTargetPercent', 85);
    }

    /** @return array<string, array{int}> */
    public static function metasInvalidas(): array
    {
        return ['zero' => [0], 'acima' => [101]];
    }

    #[DataProvider('metasInvalidas')]
    public function test_meta_fora_de_1_a_100_e_recusada(int $target): void
    {
        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)->set('slaTargetPercent', $target)->call('saveSla')
            ->assertHasErrors(['slaTargetPercent'])->assertSee('A meta vai de 1 a 100%.');
    }

    public function test_so_admin_salva_o_sla(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]));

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
        Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)->set($field, $value)->call('saveSla')
            ->assertHasErrors([$field])->assertSee($field === 'slaMinutes' ? 'O SLA vai de 1 a 1440 minutos.' : 'A meta vai de 1 a 100%.');
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    public function test_horario_no_painel_do_desenho(): void
    {
        BusinessHour::create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $xpath = $this->xpath(Livewire::actingAs($this->admin())->test(BusinessHoursPage::class)->html());
        $panel = '//*[@data-panel][./*[@data-panel-header]//h2[normalize-space()="%s"]]';

        foreach (['Faixas de atendimento' => 'saveHours', 'Feriados' => 'addHoliday', 'Prazo de primeira resposta (SLA)' => 'saveSla', 'Resposta automática fora do horário' => 'saveMessage'] as $title => $submit) {
            $this->assertSame(1, $xpath->query(sprintf($panel, $title).'//form[@*[name()="wire:submit"]="'.$submit.'"]')->length, $title);
        }

        $day = sprintf($panel, 'Faixas de atendimento').'//*[@*[name()="wire:key"]="day-%d"]';
        $this->assertSame(1, $xpath->query(sprintf($day, 1).'/*[@data-day-name][normalize-space()="Segunda-feira"]')->length);
        $this->assertSame(1, $xpath->query(sprintf($day, 1).'/*[@data-day-windows]//input[@type="time"]/ancestor::*[@*[name()="wire:key"]="day-1-0"]')->length);
        $this->assertSame(1, $xpath->query(sprintf($day, 0).'/*[@data-day-windows][normalize-space()="Fechado"]')->length);
    }
}
