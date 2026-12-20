<?php

namespace Tests\Feature\Livewire;

use App\Enums\UserRole;
use App\Livewire\Settings\AutoClose;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use App\Settings\AutoCloseSettings;
use App\Settings\SettingStore;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_repeat;

class AutoClosePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_pagina_do_encerramento_automatico_so_abre_para_admin(): void
    {
        foreach ([UserRole::ATENDENTE, UserRole::SUPERVISOR] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/configuracoes/encerramento-automatico')->assertForbidden();
        }

        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/encerramento-automatico')->assertOk()->assertSeeLivewire(AutoClose::class);
    }

    public function test_abre_com_os_padroes(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class)
            ->assertSet('enabled', true)
            ->assertSet('idleHours', 24)
            ->assertSet('idleMinutes', 0)
            ->assertSet('warnEnabled', false)
            ->assertSet('afterWarnHours', 1)
            ->assertSet('afterWarnMinutes', 0)
            ->assertSet('farewellEnabled', false)
            ->assertSet('businessHoursOnly', false)
            ->assertSet('reopenHours', 24)
            ->assertSet('warnMessage', AutoCloseSettings::DEFAULT_WARN)
            ->assertSee('Encerramento automático');
    }

    public function test_salva_e_mostra_a_previa_com_nome_e_protocolo(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class)
            ->set('enabled', false)
            ->set('idleHours', 2)
            ->set('idleMinutes', 30)
            ->set('warnEnabled', true)
            ->set('warnMessage', 'Oi {{nome}}, falta pouco para o {{protocolo}}.')
            ->set('afterWarnHours', 0)
            ->set('afterWarnMinutes', 45)
            ->set('farewellEnabled', true)
            ->set('businessHoursOnly', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Encerramento automático salvo.')
            ->assertSee('Oi Maria, falta pouco para o 2026-000123.');

        $this->assertFalse(AutoCloseSettings::enabled());
        $this->assertSame(150, AutoCloseSettings::idleMinutes());
        $this->assertTrue(AutoCloseSettings::warnEnabled());
        $this->assertSame('Oi {{nome}}, falta pouco para o {{protocolo}}.', AutoCloseSettings::warnMessage());
        $this->assertSame(45, AutoCloseSettings::closeAfterWarnMinutes());
        $this->assertTrue(AutoCloseSettings::farewellEnabled());
        $this->assertTrue(AutoCloseSettings::businessHoursOnly());
    }

    public function test_salva_a_janela_de_reabertura_mesmo_com_o_encerramento_desligado(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class)
            ->set('enabled', false)
            ->set('reopenHours', 48)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(48, AutoCloseSettings::reopenHours());
    }

    #[DataProvider('janelasInvalidas')]
    public function test_janela_de_reabertura_fora_da_faixa_da_erro_e_nao_grava(mixed $value): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class)
            ->set('reopenHours', $value)
            ->call('save')
            ->assertHasErrors(['reopenHours']);

        $this->assertSame(24, AutoCloseSettings::reopenHours());
        $this->assertNull(SettingStore::get('auto_close.reopen_hours'));
    }

    /** @return array<string, array{mixed}> */
    public static function janelasInvalidas(): array
    {
        return ['acima' => [169], 'negativo' => [-1], 'texto' => ['abc']];
    }

    public function test_tempo_fora_da_faixa_e_texto_longo_sao_recusados(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class)
            ->set('idleHours', 0)->set('idleMinutes', 14)
            ->set('afterWarnHours', 168)->set('afterWarnMinutes', 1)
            ->set('warnMessage', str_repeat('a', 501))
            ->set('farewellEnabled', true)->set('farewellMessage', '')
            ->call('save')
            ->assertHasErrors(['idleMinutes', 'afterWarnMinutes', 'warnMessage', 'farewellMessage'])
            ->assertSee('O tempo vai de 15 minutos a 30 dias.')
            ->assertSee('A espera vai de 15 minutos a 7 dias.')
            ->assertSee('O texto passa de 500 caracteres.');

        $component->set('idleHours', 720)->set('idleMinutes', 1)->call('save')->assertHasErrors('idleMinutes');
        $this->assertSame(1440, AutoCloseSettings::idleMinutes());
    }

    public function test_quem_nao_e_admin_nao_salva_nem_forjando_a_chamada(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $forged = new AutoClose;
        $forged->enabled = false;

        try {
            $forged->save();
            $this->fail('A chamada forjada passou.');
        } catch (AuthorizationException) {
            $this->assertTrue(AutoCloseSettings::enabled());
        }
    }

    public function test_campo_de_tempo_vazio_da_erro_de_faixa_e_nao_grava(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        // Chamada direta: o `set` do teste do Livewire manda cada valor numa requisição e perde o vazio.
        foreach (['idleHours' => 'idleMinutes', 'idleMinutes' => 'idleMinutes', 'afterWarnHours' => 'afterWarnMinutes', 'afterWarnMinutes' => 'afterWarnMinutes'] as $field => $error) {
            foreach (['', null] as $empty) {
                $component = new AutoClose;
                $component->enabled = false;
                $component->$field = $empty;

                try {
                    $component->save();
                    $this->fail("Salvou com {$field} vazio.");
                } catch (ValidationException $e) {
                    $this->assertArrayHasKey($error, $e->errors());
                }
            }
        }

        $this->assertTrue(AutoCloseSettings::enabled());
    }

    public function test_limites_exatos_das_faixas(): void
    {
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class);
        $page->set('idleHours', 0)->set('idleMinutes', 15)->call('save')->assertHasNoErrors();
        $this->assertSame(15, AutoCloseSettings::idleMinutes());

        $page->set('idleHours', 720)->set('idleMinutes', 0)->set('afterWarnHours', 168)->set('afterWarnMinutes', 0)->call('save')->assertHasNoErrors();
        $this->assertSame(43200, AutoCloseSettings::idleMinutes());
        $this->assertSame(10080, AutoCloseSettings::closeAfterWarnMinutes());

        $page->set('afterWarnMinutes', 1)->call('save')->assertHasErrors('afterWarnMinutes');
        $page->set('afterWarnMinutes', 0)->set('idleMinutes', 1)->call('save')->assertHasErrors('idleMinutes');
    }

    /** @return array<string, array{string}> */
    public static function textosDeMensagem(): array
    {
        return ['aviso' => ['warnMessage'], 'despedida' => ['farewellMessage']];
    }

    #[DataProvider('textosDeMensagem')]
    public function test_contador_e_previa_acompanham_o_texto_digitado_com_as_quebras_de_linha(string $campo): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class)
            ->set($campo, "Olá, {{nome}}!\nÁgua é vida")
            ->assertSee('26 / '.AutoCloseSettings::MAX_MESSAGE)
            ->assertSee("Olá, Maria!\nÁgua é vida", false);
    }

    public function test_previa_da_despedida_vazia_usa_o_padrao_dela_e_nao_escreve_no_banco(): void
    {
        $tickets = Ticket::query()->count();
        $contacts = Contact::query()->count();

        Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class)
            ->set('farewellMessage', '')
            ->assertSee('Encerramos o atendimento 2026-000123 por falta de resposta.');

        $this->assertSame($tickets, Ticket::query()->count());
        $this->assertSame($contacts, Contact::query()->count());
    }

    public function test_texto_so_e_obrigatorio_com_a_chave_ligada_e_desligada_grava_o_padrao(): void
    {
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class)
            ->set('warnEnabled', false)->set('warnMessage', '')
            ->set('farewellEnabled', false)->set('farewellMessage', '')
            ->call('save')->assertHasNoErrors();

        $this->assertSame(AutoCloseSettings::DEFAULT_WARN, AutoCloseSettings::warnMessage());
        $this->assertSame(AutoCloseSettings::DEFAULT_FAREWELL, AutoCloseSettings::farewellMessage());

        $page->set('warnEnabled', true)->set('warnMessage', '')->call('save')->assertHasErrors('warnMessage');
        $page->set('warnEnabled', false)->set('warnMessage', str_repeat('a', 501))->call('save')->assertHasErrors('warnMessage');
    }

    public function test_reabertura_chegando_como_texto_e_gravada_como_numero(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $component = new AutoClose;
        $component->reopenHours = '48';
        $component->save();

        $this->assertSame(48, AutoCloseSettings::reopenHours());
    }

    public function test_campos_de_tempo_vazios_trazem_a_mensagem_de_cada_faixa(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ([
            ['idleMinutes', 'idleMinutes', 'O tempo vai de 15 minutos a 30 dias.'],
            ['afterWarnMinutes', 'afterWarnMinutes', 'A espera vai de 15 minutos a 7 dias.'],
            ['reopenHours', 'reopenHours', 'Use de 0 a 168 horas.'],
        ] as [$field, $error, $message]) {
            foreach (['', null] as $empty) {
                $component = new AutoClose;
                $component->$field = $empty;

                try {
                    $component->save();
                    $this->fail("Salvou com {$field} vazio.");
                } catch (ValidationException $e) {
                    $this->assertSame([$error => [$message]], $e->errors());
                }
            }
        }

        $this->assertSame(24, AutoCloseSettings::reopenHours());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function temposInvalidos(): array
    {
        return [
            'minutos em texto' => [['idleHours' => 1, 'idleMinutes' => 'abc'], 'idleMinutes'],
            'horas em texto' => [['idleHours' => 'abc', 'idleMinutes' => 30], 'idleMinutes'],
            'horas negativas com total na faixa' => [['idleHours' => -1, 'idleMinutes' => 1500], 'idleMinutes'],
            'minutos em -1 com total na faixa' => [['idleHours' => 1, 'idleMinutes' => -1], 'idleMinutes'],
            'minutos negativos com total na faixa' => [['idleHours' => 25, 'idleMinutes' => -60], 'idleMinutes'],
            'espera: horas negativas com total na faixa' => [['afterWarnHours' => -1, 'afterWarnMinutes' => 75], 'afterWarnMinutes'],
            'espera: minutos negativos com total na faixa' => [['afterWarnHours' => 2, 'afterWarnMinutes' => -60], 'afterWarnMinutes'],
        ];
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('temposInvalidos')]
    public function test_tempo_negativo_ou_em_texto_e_recusado_mesmo_com_total_na_faixa(array $values, string $error): void
    {
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class);

        foreach ($values as $field => $value) {
            $page->set($field, $value);
        }

        $page->call('save')->assertHasErrors([$error]);

        $this->assertSame(1440, AutoCloseSettings::idleMinutes());
        $this->assertSame(60, AutoCloseSettings::closeAfterWarnMinutes());
    }

    public function test_texto_da_despedida_longo_traz_a_mensagem_dele_e_texto_so_de_espacos_grava_o_padrao(): void
    {
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class)
            ->set('farewellMessage', str_repeat('a', 501))
            ->call('save')
            ->assertHasErrors(['farewellMessage'])
            ->assertSee('O texto passa de 500 caracteres.');

        $this->assertSame(AutoCloseSettings::DEFAULT_FAREWELL, AutoCloseSettings::farewellMessage());

        $page->set('farewellMessage', str_repeat('a', 500))->call('save')->assertHasNoErrors();
        $this->assertSame(str_repeat('a', 500), AutoCloseSettings::farewellMessage());

        $page->set('warnMessage', '   ')->set('farewellMessage', '   ')->call('save')->assertHasNoErrors();
        $this->assertSame(AutoCloseSettings::DEFAULT_WARN, AutoCloseSettings::warnMessage());
        $this->assertSame(AutoCloseSettings::DEFAULT_FAREWELL, AutoCloseSettings::farewellMessage());

        $page->set('farewellMessage', 'Até logo, {{nome}}.')->call('save')->assertHasNoErrors();
        $this->assertSame('Até logo, {{nome}}.', AutoCloseSettings::farewellMessage());
    }

    public function test_tempos_gravados_voltam_separados_em_horas_e_minutos(): void
    {
        AutoCloseSettings::save(['idle_minutes' => 3540, 'close_after_warn_minutes' => 150]);

        Livewire::actingAs(User::factory()->admin()->create())->test(AutoClose::class)
            ->assertSet('idleHours', 59)
            ->assertSet('idleMinutes', 0)
            ->assertSet('afterWarnHours', 2)
            ->assertSet('afterWarnMinutes', 30);
    }
}
