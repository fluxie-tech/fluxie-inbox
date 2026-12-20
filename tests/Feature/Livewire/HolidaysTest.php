<?php

namespace Tests\Feature\Livewire;

use App\Actions\Holidays\ImportHolidays;
use App\Enums\HolidayKind;
use App\Enums\UserRole;
use App\Livewire\Settings\Holidays;
use App\Models\Holiday;
use App\Models\User;
use App\Services\Holidays\HolidayImportParser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use Tests\TestCase;

use function array_column;
use function json_encode;
use function str_repeat;

class HolidaysTest extends TestCase
{
    use RefreshDatabase;

    public function test_pagina_de_feriados_so_abre_para_admin(): void
    {
        foreach ([UserRole::ATENDENTE, UserRole::SUPERVISOR] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/configuracoes/feriados')->assertForbidden();
        }

        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/feriados')->assertOk()->assertSeeLivewire(Holidays::class);
    }

    public function test_lista_agrupa_os_feriados_por_ano_em_ordem(): void
    {
        Holiday::create(['date' => '2027-01-01', 'name' => 'Confraternização', 'kind' => HolidayKind::NACIONAL, 'closes' => true]);
        Holiday::create(['date' => '2026-12-25', 'name' => 'Natal', 'kind' => HolidayKind::NACIONAL, 'closes' => true]);
        Holiday::create(['date' => '2026-04-21', 'name' => 'Tiradentes', 'kind' => HolidayKind::NACIONAL, 'closes' => true]);

        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class);

        $this->assertSame([2026, 2027], $component->viewData('holidaysByYear')->keys()->all());
        $this->assertSame(['Tiradentes', 'Natal'], $component->viewData('holidaysByYear')[2026]->pluck('name')->all());
        $component->assertSeeInOrder(['2026', 'Tiradentes', 'Natal', '2027', 'Confraternização']);
    }

    public function test_cadastra_e_remove_feriado_com_data_unica(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('holidayDate', '2026-12-25')
            ->set('holidayName', 'Natal')
            ->call('addHoliday')
            ->assertHasNoErrors();

        $holiday = Holiday::query()->sole();
        $this->assertSame(HolidayKind::MANUAL, $holiday->kind);
        $this->assertTrue($holiday->closes);

        $component->set('holidayDate', '2026-12-25')->set('holidayName', 'Outro')->call('addHoliday')->assertHasErrors('holidayDate');
        $component->set('holidayDate', '')->set('holidayName', '')->call('addHoliday')->assertHasErrors(['holidayDate', 'holidayName']);

        $component->call('removeHoliday', $holiday->id);
        $this->assertSame(0, Holiday::query()->count());
    }

    public function test_erro_de_um_campo_some_quando_ele_muda_e_os_outros_ficam(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->call('addHoliday')->assertHasErrors(['holidayDate', 'holidayName'])
            ->set('holidayName', 'Balanço')
            ->assertHasNoErrors('holidayName')
            ->assertHasErrors('holidayDate');
    }

    public function test_liga_e_desliga_a_empresa_fecha(): void
    {
        $holiday = Holiday::create(['date' => '2026-12-25', 'name' => 'Natal', 'kind' => HolidayKind::NACIONAL, 'closes' => true]);
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class);

        $component->call('setCloses', $holiday->id, false);
        $this->assertFalse($holiday->refresh()->closes);

        $component->call('setCloses', $holiday->id, true);
        $this->assertTrue($holiday->refresh()->closes);
    }

    public function test_cadastro_a_mao_grava_o_tipo_escolhido(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('holidayDate', '2026-09-08')->set('holidayName', 'Padroeira')->set('holidayKind', 'municipal')
            ->call('addHoliday')->assertHasNoErrors();

        $holiday = Holiday::query()->sole();
        $this->assertSame(HolidayKind::MUNICIPAL, $holiday->kind);
        $this->assertTrue($holiday->closes);
    }

    public function test_facultativo_a_mao_entra_sem_fechar(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('holidayDate', '2026-12-24')->set('holidayName', 'Véspera')->set('holidayKind', 'facultativo')
            ->call('addHoliday')->assertHasNoErrors();

        $holiday = Holiday::query()->sole();
        $this->assertSame(HolidayKind::FACULTATIVO, $holiday->kind);
        $this->assertFalse($holiday->closes);
    }

    public function test_tipo_invalido_e_recusado(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('holidayDate', '2026-12-25')->set('holidayName', 'Natal')->set('holidayKind', 'feriadao')
            ->call('addHoliday')->assertHasErrors('holidayKind')
            ->set('holidayKind', '')->call('addHoliday')->assertHasErrors('holidayKind');

        $this->assertSame(0, Holiday::query()->count());
    }

    public function test_trocar_o_tipo_nao_mexe_no_fecha(): void
    {
        $holiday = Holiday::create(['date' => '2026-12-24', 'name' => 'Véspera', 'kind' => HolidayKind::FACULTATIVO, 'closes' => false]);

        Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)->call('setKind', $holiday->id, 'nacional');

        $holiday->refresh();
        $this->assertSame(HolidayKind::NACIONAL, $holiday->kind);
        $this->assertFalse($holiday->closes);
    }

    public function test_set_kind_e_admin_somente_e_recusa_tipo_invalido(): void
    {
        $holiday = Holiday::create(['date' => '2026-12-25', 'name' => 'Natal', 'kind' => HolidayKind::NACIONAL, 'closes' => true]);

        $this->actingAs(User::factory()->supervisor()->create());
        try {
            (new Holidays)->setKind($holiday->id, 'municipal');
            $this->fail('A chamada forjada passou.');
        } catch (AuthorizationException) {
            $this->assertSame(HolidayKind::NACIONAL, $holiday->refresh()->kind);
        }

        Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)->call('setKind', $holiday->id, 'xyz');
        $this->assertSame(HolidayKind::NACIONAL, $holiday->refresh()->kind);
    }

    public function test_supervisor_nao_monta_o_componente(): void
    {
        Livewire::actingAs(User::factory()->supervisor()->create())->test(Holidays::class)->assertForbidden();
    }

    public function test_o_prompt_so_aparece_com_os_quatro_campos_preenchidos(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('promptCity', 'Ribeirão Preto')
            ->set('promptUf', 'sp')
            ->set('promptFrom', '2026-11-26')
            ->assertDontSee('entre 26/11/2026');

        $this->assertSame('SP', $component->get('promptUf'));

        $component->set('promptTo', '2027-12-31')->assertSee('Ribeirão Preto/SP')->assertSee('entre 26/11/2026 e 31/12/2027');
    }

    private function arquivo(): UploadedFile
    {
        $json = json_encode([
            ['data' => '2026-12-25', 'nome' => 'Natal', 'tipo' => 'nacional'],
            ['data' => '2026-12-24', 'nome' => 'Véspera de Natal', 'tipo' => 'facultativo'],
            ['data' => '2026-11-20', 'nome' => 'Consciência Negra', 'tipo' => 'nacional'],
            ['data' => 'xx', 'nome' => 'Quebrado', 'tipo' => 'nacional'],
        ]);

        return UploadedFile::fake()->createWithContent('feriados.json', $json);
    }

    public function test_enviar_o_arquivo_mostra_a_previa_sem_gravar(): void
    {
        Holiday::create(['date' => '2026-11-20', 'name' => 'Consciência', 'kind' => HolidayKind::MANUAL, 'closes' => true]);

        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('importFile', $this->arquivo());

        $this->assertSame(['new', 'new', 'exists', 'error'], array_column($component->get('preview'), 'state'));
        $this->assertSame(1, Holiday::query()->count());
    }

    public function test_importar_grava_e_avisa_quantos(): void
    {
        Holiday::create(['date' => '2026-11-20', 'name' => 'Consciência', 'kind' => HolidayKind::MANUAL, 'closes' => true]);

        Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('importFile', $this->arquivo())
            ->call('import')
            ->assertSet('imported', 2)
            ->assertSet('preview', []);

        $this->assertSame(3, Holiday::query()->count());
        $this->assertFalse(Holiday::query()->where('kind', HolidayKind::FACULTATIVO)->sole()->closes);
        $this->assertTrue(Holiday::query()->where('kind', HolidayKind::NACIONAL)->where('name', 'Natal')->sole()->closes);
    }

    public function test_arquivo_invalido_mostra_um_erro_e_nao_mostra_importar(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('importFile', UploadedFile::fake()->createWithContent('f.json', 'isto não é json'))
            ->assertSet('importError', 'O arquivo não é uma lista JSON de feriados.')
            ->assertSet('preview', []);
    }

    public function test_arquivo_grande_ou_de_outro_tipo_e_recusado(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('importFile', UploadedFile::fake()->create('f.json', 101))
            ->assertHasErrors('importFile')
            ->assertSee('Envie um arquivo .json de até 100 KB.');

        $component->set('importFile', UploadedFile::fake()->createWithContent('f.txt', '[]'))->assertHasErrors('importFile');
    }

    public function test_arquivo_enviado_que_sumiu_do_disco_temporario_mostra_aviso_e_nao_grava(): void
    {
        // Disco só deste teste (por processo, em paralelo): apagar o diretório não leva junto o envio de outro teste.
        Storage::fake(FileUploadConfiguration::disk());

        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('importFile', $this->arquivo());

        // A limpeza do `livewire-tmp` apaga o diretório inteiro depois de 24 h.
        Storage::disk(FileUploadConfiguration::disk())->deleteDirectory(FileUploadConfiguration::directory());

        $component->call('import')
            ->assertHasNoErrors()
            ->assertSet('importError', 'O arquivo enviado expirou. Envie de novo.');

        $this->assertSame(0, Holiday::query()->count());
    }

    public function test_o_prompt_limita_cidade_e_uf_no_servidor(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('promptCity', '  '.str_repeat('A', 100).'  ')
            ->set('promptUf', 's1p9x')
            ->set('promptFrom', '2026-11-26')
            ->set('promptTo', '2027-12-31');

        $this->assertSame('SP', $component->get('promptUf'));
        $component->assertSee(str_repeat('A', 80).'/SP')->assertDontSee(str_repeat('A', 81));
    }

    public function test_o_prompt_exige_datas_reais_e_periodo_em_ordem(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('promptCity', 'Ribeirão Preto')
            ->set('promptUf', 'SP')
            ->set('promptFrom', '2026-02-31')
            ->set('promptTo', '2027-12-31')
            ->assertDontSee('Ribeirão Preto/SP');

        $component->set('promptFrom', '2027-12-31')->set('promptTo', '2026-11-26')->assertDontSee('Ribeirão Preto/SP');
        $component->set('promptFrom', '2026-11-26')->set('promptTo', 'sem data')->assertDontSee('Ribeirão Preto/SP');
        $component->set('promptFrom', '2026-11-26')->set('promptTo', '2026-11-26')->assertSee('Ribeirão Preto/SP');
    }

    public function test_updated_hooks_sao_so_do_admin(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->expectException(AuthorizationException::class);
        (new Holidays)->updatedPromptUf();
    }

    public function test_importar_sem_arquivo_nao_grava_nem_avisa_e_tirar_o_arquivo_limpa_a_previa(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->call('import')
            ->assertSet('imported', null)
            ->assertSet('importError', null);
        $this->assertSame(0, Holiday::query()->count());

        $component->set('importFile', $this->arquivo())->assertCount('preview', 4);
        $component->set('importFile', null)->assertSet('preview', [])->assertSet('importError', null);
        $this->assertSame(0, Holiday::query()->count());
    }

    public function test_cancelar_limpa_a_previa(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('importFile', $this->arquivo())
            ->assertCount('preview', 4)
            ->call('cancelImport')
            ->assertSet('preview', [])
            ->assertSet('importFile', null);
    }

    public function test_importar_e_admin_somente(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $forged = new Holidays;

        foreach ([
            fn (Holidays $c) => $c->import(new HolidayImportParser, new ImportHolidays),
            fn (Holidays $c) => $c->updatedImportFile(new HolidayImportParser),
            fn (Holidays $c) => $c->cancelImport(),
        ] as $call) {
            try {
                $call($forged);
                $this->fail('A chamada forjada passou.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_quem_nao_e_admin_nao_mexe_nem_forjando_a_chamada(): void
    {
        $holiday = Holiday::create(['date' => '2026-12-25', 'name' => 'Natal', 'kind' => HolidayKind::NACIONAL, 'closes' => true]);
        $this->actingAs(User::factory()->supervisor()->create());
        $forged = new Holidays;
        $forged->holidayDate = '2026-12-26';
        $forged->holidayName = 'Forjado';

        foreach ([
            fn (Holidays $c) => $c->addHoliday(),
            fn (Holidays $c) => $c->removeHoliday($holiday->id),
            fn (Holidays $c) => $c->setCloses($holiday->id, false),
        ] as $call) {
            try {
                $call($forged);
                $this->fail('A chamada forjada passou.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(1, Holiday::query()->count());
        $this->assertTrue($holiday->refresh()->closes);
    }

    public function test_cadastro_apara_o_nome_limpa_o_formulario_e_recusa_tipo_com_a_mensagem_certa(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('holidayDate', '2026-12-25')->set('holidayName', 'Natal')->set('holidayKind', 'feriadao')
            ->call('addHoliday')
            ->assertHasErrors(['holidayKind' => 'Escolha o tipo do feriado.']);

        $component->set('holidayName', '  Padroeira  ')->set('holidayKind', 'municipal')
            ->call('addHoliday')
            ->assertHasNoErrors()
            ->assertSet('holidayDate', '')
            ->assertSet('holidayName', '')
            ->assertSet('holidayKind', 'manual');

        $this->assertSame('Padroeira', Holiday::query()->sole()->name);
    }

    public function test_uf_do_prompt_vira_maiuscula_com_letras_acentuadas_e_texto_quebrado_vira_vazio(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('promptUf', 'çãx')
            ->assertSet('promptUf', 'ÇÃ');

        $this->actingAs(User::factory()->admin()->create());
        $forged = new Holidays;
        $forged->promptUf = "\xB1\xB1";
        $forged->updatedPromptUf();

        $this->assertSame('', $forged->promptUf);
    }

    public function test_prompt_conta_caracteres_e_nao_bytes_e_pede_cidade(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('promptCity', str_repeat('Ã', 50))
            ->set('promptUf', 'çã')
            ->set('promptFrom', '2026-11-26')
            ->set('promptTo', '2027-12-31')
            ->assertSee(str_repeat('Ã', 50).'/ÇÃ');

        $component->set('promptCity', '   ')->assertSet('promptCity', '   ');
        $this->assertNull($component->viewData('prompt'));
    }

    public function test_importar_arquivo_ruim_descarta_o_arquivo_e_mostra_o_erro(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('importFile', UploadedFile::fake()->createWithContent('f.json', 'isto não é json'))
            ->call('import')
            ->assertSet('importFile', null)
            ->assertSet('imported', null)
            ->assertSet('importError', 'O arquivo não é uma lista JSON de feriados.');

        $this->assertSame(0, Holiday::query()->count());
    }

    public function test_previa_traz_data_dia_da_semana_tipo_e_situacao_de_cada_linha(): void
    {
        Holiday::create(['date' => '2026-12-24', 'name' => 'Véspera', 'kind' => HolidayKind::MANUAL, 'closes' => true]);
        $json = json_encode([
            ['data' => '2026-12-25', 'nome' => 'Natal', 'tipo' => 'nacional'],
            ['data' => '2026-12-24', 'nome' => 'Véspera', 'tipo' => 'facultativo'],
            ['data' => '2026-12-26', 'nome' => 'Sábado', 'tipo' => 'manual'],
            ['data' => 'xx', 'nome' => 'Quebrado', 'tipo' => 'nacional'],
        ], JSON_THROW_ON_ERROR);

        $component = Livewire::actingAs(User::factory()->admin()->create())->test(Holidays::class)
            ->set('importFile', UploadedFile::fake()->createWithContent('feriados.json', $json));

        $this->assertSame([
            ['date' => '25/12/2026', 'weekday' => 'sex', 'name' => 'Natal', 'kind' => 'nacional', 'kindLabel' => HolidayKind::NACIONAL->label(), 'state' => 'new', 'status' => 'Novo'],
            ['date' => '24/12/2026', 'weekday' => 'qui', 'name' => 'Véspera', 'kind' => 'facultativo', 'kindLabel' => HolidayKind::FACULTATIVO->label(), 'state' => 'exists', 'status' => 'Já cadastrado'],
            ['date' => '26/12/2026', 'weekday' => 'sáb', 'name' => 'Sábado', 'kind' => '', 'kindLabel' => '', 'state' => 'error', 'status' => 'Tipo desconhecido (use nacional, estadual, municipal ou facultativo).'],
            ['date' => '—', 'weekday' => '', 'name' => 'Quebrado', 'kind' => 'nacional', 'kindLabel' => HolidayKind::NACIONAL->label(), 'state' => 'error', 'status' => 'Data inválida.'],
        ], $component->get('preview'));
    }
}
