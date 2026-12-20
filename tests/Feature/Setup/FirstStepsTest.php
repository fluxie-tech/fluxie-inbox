<?php

namespace Tests\Feature\Setup;

use App\Enums\ChannelStatus;
use App\Enums\UserRole;
use App\Livewire\Setup\FirstSteps;
use App\Models\Channel;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workflow;
use App\Services\Bot\DefaultWorkflow;
use App\Services\Setup\ApplySegment;
use App\Services\Setup\SetupState;
use App\Settings\CompanySettings;
use App\Settings\SettingStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

use function str_repeat;
use function substr_count;

class FirstStepsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startFreshInstall();
    }

    public function test_atendente_nao_abre(): void
    {
        $this->actingAs(User::factory()->create())->get('/primeiros-passos')->assertForbidden();
    }

    public function test_papel_retirado_com_a_tela_aberta_barra_a_acao(): void
    {
        $user = User::factory()->admin()->create();
        $page = Livewire::actingAs($user)->test(FirstSteps::class);
        $user->forceFill(['role' => UserRole::ATENDENTE])->save();

        $page->call('skip')->assertForbidden();

        $this->assertFalse(SetupState::concluded());
    }

    public function test_concluida_responde_404(): void
    {
        SetupState::markConcluded();

        $this->actingAs(User::factory()->admin()->create())->get('/primeiros-passos')->assertNotFound();
    }

    public function test_tela_limpa_sem_a_navegacao_e_com_o_sair(): void
    {
        $html = (string) $this->actingAs(User::factory()->admin()->create())->get('/primeiros-passos')->assertOk()->getContent();

        $this->assertStringNotContainsString(route('inbox'), $html);
        $this->assertStringNotContainsString(route('contatos'), $html);
        $this->assertStringContainsString(route('logout'), $html);
    }

    #[DataProvider('passos')]
    public function test_a_tela_diz_em_que_passo_esta(string $step, string $texto): void
    {
        SetupState::setStep($step);
        $channel = Channel::factory()->create(['waha_session' => 'principal']);
        SettingStore::put(SetupState::CHANNEL_KEY, $channel->id, 'int');

        $this->actingAs(User::factory()->admin()->create())->get('/primeiros-passos')->assertOk()->assertSee($texto);
    }

    #[DataProvider('passos')]
    public function test_o_titulo_da_aba_inclui_o_passo(string $step, string $texto): void
    {
        SetupState::setStep($step);
        $channel = Channel::factory()->create(['waha_session' => 'principal']);
        SettingStore::put(SetupState::CHANNEL_KEY, $channel->id, 'int');

        $this->actingAs(User::factory()->admin()->create())->get('/primeiros-passos')->assertOk()->assertSee('Primeiros passos · '.$texto.' · ', false);
    }

    /** @return array<string, array{string, string}> */
    public static function passos(): array
    {
        return [
            'empresa' => ['empresa', 'Passo 1 de 3'],
            'segmento' => ['segmento', 'Passo 2 de 3'],
            'canal' => ['canal', 'Passo 3 de 3'],
        ];
    }

    public function test_canal_recem_criado_nao_repete_a_sessao_igual_ao_nome_e_diz_que_aguarda_conexao(): void
    {
        SetupState::setStep('canal');
        $channel = Channel::factory()->create(['name' => 'principal', 'waha_session' => 'principal', 'status' => ChannelStatus::STOPPED]);
        SettingStore::put(SetupState::CHANNEL_KEY, $channel->id, 'int');

        Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)
            ->assertSee('principal')
            ->assertDontSee('Sessão')
            ->assertSee('Aguardando conexão')
            ->assertDontSee('Parado');
    }

    public function test_canal_do_assistente_mostra_so_nome_sessao_estado_e_as_instrucoes(): void
    {
        SetupState::setStep('canal');
        $channel = Channel::factory()->create(['name' => 'Canal do assistente', 'waha_session' => 'sessao-um', 'status' => ChannelStatus::SCAN_QR_CODE]);
        SettingStore::put(SetupState::CHANNEL_KEY, $channel->id, 'int');

        Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)
            ->assertSee('Canal do assistente')
            ->assertSee('sessao-um')
            ->assertSee('Aguardando QR')
            ->assertSee('Aparelhos conectados')
            ->assertDontSee('Último evento')
            ->assertDontSee('Importar histórico');
    }

    public function test_se_gravar_a_marca_do_canal_falha_o_canal_nao_fica(): void
    {
        SetupState::setStep('canal');
        Setting::saving(fn (Setting $s) => $s->key === 'setup.canal' ? throw new RuntimeException('falha') : null);

        $message = null;

        try {
            Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)->call('createChannel');
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
        }

        $this->assertSame('falha', $message);
        $this->assertSame(0, Channel::query()->count());
        $this->assertNull(SettingStore::get('setup.canal'));
    }

    public function test_empresa_grava_nome_e_avanca(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)
            ->set('name', 'Dimetal')
            ->call('saveCompany')
            ->assertHasNoErrors()
            ->assertRedirect(route('primeiros-passos'));

        $this->assertSame('Dimetal', CompanySettings::name());
        $this->assertSame('segmento', SetupState::step());
    }

    public function test_nome_comeca_vazio_na_instalacao_nova_e_vem_preenchido_se_ja_salvo(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)->assertSet('name', '');

        SettingStore::put('company.name', 'Dimetal');

        Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)->assertSet('name', 'Dimetal');
    }

    public function test_volta_no_passo_em_que_parou(): void
    {
        SetupState::setStep('canal');
        $channel = Channel::factory()->create(['name' => 'Canal do assistente', 'waha_session' => 'principal']);
        SettingStore::put('setup.canal', $channel->id, 'int');
        Channel::factory()->create(['name' => 'Outro canal', 'waha_session' => 'outro']);

        Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)
            ->assertSee('Canal do assistente')
            ->assertDontSee('Outro canal');
    }

    public function test_sem_a_marca_do_assistente_nao_retoma_canal_nenhum(): void
    {
        SetupState::setStep('canal');
        Channel::factory()->create(['name' => 'Canal alheio', 'waha_session' => 'alheio']);

        Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)->assertDontSee('Canal alheio');
    }

    public function test_nome_vazio_ou_grande_demais_e_recusado_e_o_passo_fica(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class);

        $component->set('name', '')->call('saveCompany')->assertHasErrors('name');
        $this->assertSame(1, substr_count($component->html(), 'Informe o nome da empresa.'));
        $component->set('name', str_repeat('a', 121))->call('saveCompany')->assertHasErrors('name');

        $this->assertSame('empresa', SetupState::step());
    }

    public function test_sessao_invalida_e_recusada(): void
    {
        $admin = User::factory()->admin()->create();
        app(ApplySegment::class)(ApplySegment::EM_BRANCO, $admin);

        $component = Livewire::actingAs($admin)->test(FirstSteps::class)->set('sessionName', 'com espaço')->call('createChannel')->assertHasErrors('sessionName');
        $this->assertSame(1, substr_count($component->html(), 'Use só letras, números, hífen e sublinhado.'));

        $this->assertSame(0, Channel::count());
    }

    public function test_criar_canal_duas_vezes_cria_um_so(): void
    {
        $admin = User::factory()->admin()->create();
        app(ApplySegment::class)(ApplySegment::EM_BRANCO, $admin);

        $component = Livewire::actingAs($admin)->test(FirstSteps::class)->call('createChannel');
        $component->set('sessionName', 'segundo')->call('createChannel');

        $this->assertSame(1, Channel::count());
    }

    public function test_criar_canal_fora_do_passo_do_canal_nao_cria(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)->call('createChannel');

        $this->assertSame(0, Channel::count());
    }

    public function test_escolher_segmento_fora_do_passo_do_segmento_nao_faz_nada(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)->call('chooseSegment', ApplySegment::DISTRIBUIDORA);

        $this->assertNull(SetupState::segment());
        $this->assertSame('empresa', SetupState::step());
    }

    public function test_status_depois_de_concluida_nao_faz_nada(): void
    {
        $admin = User::factory()->admin()->create();
        app(ApplySegment::class)(ApplySegment::EM_BRANCO, $admin);
        $component = Livewire::actingAs($admin)->test(FirstSteps::class)->call('createChannel');
        $channel = Channel::firstOrFail();
        $channel->update(['status' => ChannelStatus::WORKING]);
        SetupState::markConcluded();

        $component->call('onChannelStatus', ['channel_id' => $channel->id, 'status' => 'WORKING'])->assertNoRedirect();
    }

    public function test_distribuidora_no_assistente_avanca_para_o_canal(): void
    {
        $admin = User::factory()->admin()->create();
        SetupState::setStep('segmento');

        Livewire::actingAs($admin)->test(FirstSteps::class)->call('chooseSegment', ApplySegment::DISTRIBUIDORA)->assertRedirect(route('primeiros-passos'));

        $this->assertSame('canal', SetupState::step());
        $this->assertSame(ApplySegment::DISTRIBUIDORA, SetupState::segment());
    }

    public function test_criar_canal_na_distribuidora_ativa_o_atendimento_padrao(): void
    {
        $admin = User::factory()->admin()->create();
        app(ApplySegment::class)(ApplySegment::DISTRIBUIDORA, $admin);

        Livewire::actingAs($admin)->test(FirstSteps::class)->call('createChannel')->assertHasNoErrors();

        $channel = Channel::where('waha_session', 'principal')->firstOrFail();
        $this->assertSame(Workflow::where('name', DefaultWorkflow::NAME)->value('id'), $channel->workflow_id);
    }

    public function test_canal_conectado_conclui_e_vai_para_a_fila(): void
    {
        $admin = User::factory()->admin()->create();
        app(ApplySegment::class)(ApplySegment::EM_BRANCO, $admin);
        $component = Livewire::actingAs($admin)->test(FirstSteps::class)->call('createChannel');

        $channel = Channel::where('waha_session', 'principal')->firstOrFail();
        $channel->update(['status' => ChannelStatus::WORKING]);
        $component->call('onChannelStatus', ['channel_id' => $channel->id, 'status' => 'WORKING'])->assertRedirect(route('inbox'));

        $this->assertTrue(SetupState::concluded());
    }

    public function test_logo_enviada_no_assistente_vira_a_da_empresa_e_remover_volta_ao_monograma(): void
    {
        Storage::fake(config()->string('media.disk'));
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)
            ->set('photo', UploadedFile::fake()->image('logo.png', 400, 400))
            ->call('saveLogo')
            ->assertHasNoErrors();

        $path = CompanySettings::logoPath();
        $this->assertNotNull($path);
        Storage::disk(config()->string('media.disk'))->assertExists((string) $path);

        $component->call('removeLogo');

        $this->assertNull(CompanySettings::logoPath());
    }

    public function test_salvar_a_logo_sem_escolher_imagem_da_erro_e_nao_grava(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)->call('saveLogo')->assertHasErrors('photo');

        $this->assertSame('Escolha uma imagem.', $component->errors()->first('photo'));
        $this->assertNull(CompanySettings::logoPath());
    }

    public function test_logo_depois_de_concluida_responde_404_e_nao_grava(): void
    {
        Storage::fake(config()->string('media.disk'));
        $admin = User::factory()->admin()->create();
        $upload = Livewire::actingAs($admin)->test(FirstSteps::class)->set('photo', UploadedFile::fake()->image('logo.png', 400, 400));
        $remove = Livewire::actingAs($admin)->test(FirstSteps::class);
        SetupState::markConcluded();

        $upload->call('saveLogo')->assertNotFound();
        $remove->call('removeLogo')->assertNotFound();

        $this->assertNull(CompanySettings::logoPath());
    }

    public function test_segmento_desconhecido_da_erro_e_o_passo_fica(): void
    {
        $admin = User::factory()->admin()->create();
        SetupState::setStep('segmento');
        $component = Livewire::actingAs($admin)->test(FirstSteps::class)->call('chooseSegment', 'padaria')->assertNoRedirect();

        $this->assertSame('Segmento [padaria] inválido.', $component->errors()->first('segment'));
        $this->assertSame('segmento', SetupState::step());
        $this->assertNull(SetupState::segment());
    }

    public function test_status_de_outro_canal_nao_conclui_o_assistente(): void
    {
        $admin = User::factory()->admin()->create();
        app(ApplySegment::class)(ApplySegment::EM_BRANCO, $admin);
        $component = Livewire::actingAs($admin)->test(FirstSteps::class)->call('createChannel');
        Channel::query()->where('waha_session', 'principal')->firstOrFail()->update(['status' => ChannelStatus::WORKING]);
        $outro = Channel::factory()->create();

        $component->call('onChannelStatus', ['channel_id' => $outro->id, 'status' => 'WORKING'])->assertNoRedirect();
        $component->call('onChannelStatus')->assertNoRedirect();

        $this->assertFalse(SetupState::concluded());
    }

    /** @return array<string, array{string, list<string>}> */
    public static function acoes(): array
    {
        return [
            'logo' => ['saveLogo', []],
            'remover logo' => ['removeLogo', []],
            'empresa' => ['saveCompany', []],
            'segmento' => ['chooseSegment', [ApplySegment::DISTRIBUIDORA]],
            'canal' => ['createChannel', []],
            'pular' => ['skip', []],
        ];
    }

    /** @param  list<string>  $args */
    #[DataProvider('acoes')]
    public function test_toda_acao_responde_404_depois_de_concluida_e_403_sem_o_papel_de_admin(string $acao, array $args): void
    {
        $admin = User::factory()->admin()->create();
        $concluida = Livewire::actingAs($admin)->test(FirstSteps::class);
        $semPapel = Livewire::actingAs($admin)->test(FirstSteps::class);

        $admin->forceFill(['role' => UserRole::ATENDENTE])->save();
        $semPapel->call($acao, ...$args)->assertForbidden();

        $admin->forceFill(['role' => UserRole::ADMIN])->save();
        SetupState::markConcluded();
        $concluida->call($acao, ...$args)->assertNotFound();

        $this->assertNull(CompanySettings::logoPath());
        $this->assertSame(0, Channel::count());
    }

    public function test_empresa_e_segmento_recarregam_a_tela_pela_navegacao_do_livewire(): void
    {
        $admin = User::factory()->admin()->create();

        $empresa = Livewire::actingAs($admin)->test(FirstSteps::class)->set('name', 'Dimetal')->call('saveCompany');
        $segmento = Livewire::actingAs($admin)->test(FirstSteps::class)->call('chooseSegment', ApplySegment::DISTRIBUIDORA);

        $this->assertTrue($empresa->effects['redirectUsingNavigate'] ?? false);
        $this->assertTrue($segmento->effects['redirectUsingNavigate'] ?? false);
    }

    public function test_status_de_canal_que_nao_e_o_do_assistente_nao_redesenha_a_tela(): void
    {
        $admin = User::factory()->admin()->create();
        $semCanal = Livewire::actingAs($admin)->test(FirstSteps::class);
        app(ApplySegment::class)(ApplySegment::EM_BRANCO, $admin);
        $comCanal = Livewire::actingAs($admin)->test(FirstSteps::class)->call('createChannel');
        $outro = Channel::factory()->create();

        $this->assertArrayNotHasKey('html', $semCanal->call('onChannelStatus', ['channel_id' => $outro->id])->effects);
        $this->assertArrayNotHasKey('html', $comCanal->call('onChannelStatus', ['channel_id' => $outro->id])->effects);
        $this->assertArrayHasKey('html', $comCanal->call('onChannelStatus', ['channel_id' => Channel::query()->where('waha_session', 'principal')->value('id')])->effects);
    }

    public function test_canal_apagado_com_a_tela_aberta_nao_conclui_nem_quebra(): void
    {
        $admin = User::factory()->admin()->create();
        app(ApplySegment::class)(ApplySegment::EM_BRANCO, $admin);
        $component = Livewire::actingAs($admin)->test(FirstSteps::class)->call('createChannel');
        $id = Channel::query()->where('waha_session', 'principal')->value('id');
        Channel::query()->whereKey($id)->forceDelete();

        $component->call('onChannelStatus', ['channel_id' => $id])->assertNoRedirect();

        $this->assertFalse(SetupState::concluded());
    }

    public function test_pular_conclui_sem_canal(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(FirstSteps::class)->call('skip')->assertRedirect(route('inbox'));

        $this->assertTrue(SetupState::concluded());
        $this->assertSame(0, Channel::count());
    }
}
