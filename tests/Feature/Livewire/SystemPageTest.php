<?php

namespace Tests\Feature\Livewire;

use App\Enums\AuditAction;
use App\Enums\UpdateStatus;
use App\Jobs\ApplyUpdateJob;
use App\Livewire\Settings\System;
use App\Models\AuditLog;
use App\Models\SystemUpdate;
use App\Models\User;
use App\Services\Backup\ManualBackupState;
use App\Services\Backup\Restore\RestoreProgress;
use App\Services\Update\OpenUpdate;
use App\Settings\UpdateSettings;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Update\FakesUpdateWorld;
use Tests\TestCase;

use function array_flip;
use function array_intersect_key;
use function array_map;
use function json_encode;
use function str_repeat;

class SystemPageTest extends TestCase
{
    use FakesUpdateWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.display_timezone' => 'America/Sao_Paulo']);
        $this->prepareUpdateSettings();
    }

    public function test_so_admin_entra(): void
    {
        $this->get('/configuracoes/sistema')->assertRedirect('/login');
        $this->actingAs(User::factory()->supervisor()->create())->get('/configuracoes/sistema')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/sistema')->assertOk()->assertSee('Sistema');
    }

    public function test_mostra_a_versao_instalada_e_a_disponivel(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
            ->assertSee('0.1.0')
            ->assertSee('0.2.0')
            ->assertSee('Ver novidades')
            ->assertSee('Testar conexão')
            ->assertSee('Atualizar para 0.2.0');
    }

    #[DataProvider('consultasSemVersaoNova')]
    public function test_sem_versao_nova_so_diz_que_esta_na_ultima_se_a_consulta_deu_certo(?bool $consulta, string $diz, string $naoDiz): void
    {
        UpdateSettings::setLatest(['tag' => 'v0.1.0', 'published_at' => '2026-11-17T10:00:00Z', 'notes_url' => 'https://github.com/x', 'compose_url' => self::RELEASE_URL]);
        $consulta === null || UpdateSettings::recordCheck($consulta, $consulta ? null : 'sem rede');

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->assertSee($diz)->assertDontSee($naoDiz);
    }

    /** @return array<string, array{?bool, string, string}> */
    public static function consultasSemVersaoNova(): array
    {
        return [
            'nunca consultou' => [null, 'Ainda não consultado', 'Você está na última versão'],
            'consulta falhou' => [false, 'Não foi possível consultar', 'Você está na última versão'],
            'consulta deu certo' => [true, 'Você está na última versão', 'Ainda não consultado'],
        ];
    }

    public function test_versao_de_desenvolvimento_nao_tem_botoes(): void
    {
        config(['fluxie.version' => null, 'fluxie.build' => 'sha-abcdef0123']);

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
            ->assertSee('desenvolvimento')
            ->assertSee('abcdef0');
    }

    public function test_token_nunca_aparece_no_html_nem_no_snapshot(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
            ->set('panelUrl', 'https://outro.example')
            ->set('tokenInput', '9|token-novo-secreto')
            ->call('saveConnection')
            ->assertSee('Token salvo em')
            ->assertSee('Trocar');

        $this->assertSame('9|token-novo-secreto', UpdateSettings::token());
        $this->assertSame('https://outro.example', UpdateSettings::panelUrl());
        $this->assertStringNotContainsString('token-novo-secreto', $component->html());
        $this->assertStringNotContainsString('token-novo-secreto', json_encode($component->snapshot));
        $this->assertStringNotContainsString('segredo-do-token', $component->html());
        $this->assertStringNotContainsString('segredo-do-token', json_encode($component->snapshot));
    }

    public function test_remover_token(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->call('removeToken');

        $this->assertNull(UpdateSettings::token());
    }

    public function test_liga_desliga_a_consulta(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->call('toggleCheck');

        $this->assertFalse(UpdateSettings::checkEnabled());
    }

    public function test_testar_conexao_tudo_certo(): void
    {
        $this->fakeWorld();

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->call('testConnection')->assertSee('Conexão com o Coolify funcionando');
    }

    public function test_testar_conexao_mostra_a_falha_em_portugues(): void
    {
        $this->world['service_get'] = [200, ['uuid' => 'svc123']];
        $this->fakeWorld();

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->call('testConnection')->assertSee('read:sensitive');
    }

    public function test_atualizar_sem_a_palavra_nao_dispara(): void
    {
        Queue::fake();

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->set('confirm', 'atualizar')->call('update')->assertSet('problem', 'Digite ATUALIZAR para confirmar.');

        $this->assertSame(0, SystemUpdate::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_atualizar_com_a_palavra_cria_audita_e_despacha(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(System::class)->set('confirm', 'ATUALIZAR')->call('update');

        $update = SystemUpdate::query()->sole();
        $this->assertSame(UpdateStatus::Conferindo, $update->status);
        $this->assertSame(['0.1.0', '0.2.0', $admin->id], [$update->from_version, $update->to_version, $update->requested_by]);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::UpdateRequested->value)->where('subject', '0.2.0')->count());
        Queue::assertPushedOn('history', ApplyUpdateJob::class, fn (ApplyUpdateJob $job): bool => $job->updateId === $update->id);
    }

    public function test_ja_ha_atualizacao_em_andamento(): void
    {
        Queue::fake();
        OpenUpdate::start(null, '0.1.0', '0.2.0');

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->set('confirm', 'ATUALIZAR')->call('update');

        $this->assertSame(1, SystemUpdate::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_recusa_com_restauracao_ou_backup_manual_rodando(): void
    {
        Queue::fake();
        app(RestoreProgress::class)->begin('Restaurando o banco', ['inspect']);

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->set('confirm', 'ATUALIZAR')->call('update')->assertSee('restauração em andamento');
        $this->assertSame(0, SystemUpdate::query()->count());

        app(RestoreProgress::class)->fail('x');
        (new ManualBackupState)->markStarted();

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->set('confirm', 'ATUALIZAR')->call('update')->assertSee('backup em andamento');
        $this->assertSame(0, SystemUpdate::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_abrir_a_confirmacao_avisa_de_compose_editado(): void
    {
        $this->world['installed_compose'] = [200, 'services:
  app:
    image: original
'];
        $this->fakeWorld();

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->call('askUpdate')->assertSet('composeEdited', true)->assertSee('editado');
    }

    public function test_atualizacao_aberta_mostra_os_passos(): void
    {
        OpenUpdate::start(null, '0.1.0', '0.2.0')?->moveTo(UpdateStatus::Backup);

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
            ->assertSee('Conferindo')
            ->assertSee('Fazendo backup')
            ->assertSee('Aplicando')
            ->assertSee('Reiniciando')
            ->assertDontSee('Atualizar para');
    }

    public function test_aberta_ha_mais_de_30_minutos_diz_sem_confirmacao(): void
    {
        $update = OpenUpdate::start(null, '0.1.0', '0.2.0');
        $update?->forceFill(['started_at' => now()->subMinutes(31)])->save();

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->assertSee('Sem confirmação há mais de 30 minutos')->assertSee('docs/deploy.md');
    }

    public function test_ultima_fechada_mostra_resultado_e_mensagem(): void
    {
        SystemUpdate::query()->create(['status' => UpdateStatus::Revertida, 'from_version' => '0.1.0', 'to_version' => '0.2.0', 'message' => 'O sistema não subiu.', 'started_at' => now()->subHour(), 'step_at' => now(), 'finished_at' => now()]);

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->assertSee('Revertida')->assertSee('O sistema não subiu.');
    }

    /** @return array<string, array{Closure(): void, string}> */
    public static function semCondicaoParaAtualizar(): array
    {
        return [
            'sem uuid do Coolify' => [fn () => config(['fluxie.resource_uuid' => null]), 'não é um Service do Coolify'],
            'versão de desenvolvimento' => [fn () => config(['fluxie.version' => null, 'fluxie.build' => 'sha-abcdef0123']), 'Não há versão nova'],
            'sem versão maior' => [fn () => config(['fluxie.version' => '0.2.0']), 'Não há versão nova'],
            'sem token' => [fn () => UpdateSettings::setToken(null), 'token da API'],
        ];
    }

    #[DataProvider('semCondicaoParaAtualizar')]
    public function test_acoes_de_atualizar_chamadas_direto_recusam_sem_condicao(Closure $arrange, string $problem): void
    {
        Queue::fake();
        Http::fake();
        $arrange();

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
            ->call('askUpdate')->assertSet('confirming', false)->assertSee($problem)
            ->set('confirm', 'ATUALIZAR')->call('update')->assertSee($problem)
            ->set('confirm', 'errada')->call('update')->assertSee($problem)->assertDontSee('Digite ATUALIZAR');

        $this->assertSame(0, SystemUpdate::query()->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    /** @return array<string, array{Closure}> */
    public static function semServicoOuVersao(): array
    {
        return array_map(fn (array $caso): array => [$caso[0]], array_intersect_key(self::semCondicaoParaAtualizar(), array_flip(['sem uuid do Coolify', 'versão de desenvolvimento'])));
    }

    /** O pré-voo grava no Coolify: sem Service ou com versão de desenvolvimento, testar a conexão não chama nada. */
    #[DataProvider('semServicoOuVersao')]
    public function test_testar_conexao_nao_chama_o_coolify_sem_service_ou_em_desenvolvimento(Closure $arrange): void
    {
        Http::fake();
        $arrange();

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->call('testConnection')->assertSet('connectionMessage', null)->assertSet('connectionErrors', []);

        Http::assertNothingSent();
    }

    public function test_token_digitado_some_do_snapshot_mesmo_com_erro_de_validacao(): void
    {
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
            ->set('panelUrl', 'sem-esquema')
            ->set('tokenInput', '9|token-digitado-secreto')
            ->call('saveConnection')
            ->assertHasErrors('panelUrl')
            ->assertSet('tokenInput', '');

        $this->assertStringNotContainsString('token-digitado-secreto', json_encode($component->snapshot));
        $this->assertSame('7|segredo-do-token', UpdateSettings::token());
    }

    /** @return array<string, array{string}> */
    public static function acoesQueNaoSalvam(): array
    {
        return ['testar conexão' => ['testConnection'], 'ligar a consulta' => ['toggleCheck'], 'atualizar a tela' => ['$refresh']];
    }

    /** O polling e as outras ações não apagam o que o admin está digitando no campo do token; o token salvo segue fora da tela. */
    #[DataProvider('acoesQueNaoSalvam')]
    public function test_token_em_digitacao_nao_some_em_outra_acao(string $method): void
    {
        $this->fakeWorld();
        $component = Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
            ->set('tokenInput', '9|token-em-digitacao')
            ->call($method)
            ->assertSet('tokenInput', '9|token-em-digitacao');

        $this->assertSame('7|segredo-do-token', UpdateSettings::token());
        $this->assertStringNotContainsString('segredo-do-token', $component->html());
        $this->assertStringNotContainsString('segredo-do-token', json_encode($component->snapshot));
    }

    public function test_token_grande_demais_nao_e_salvo(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
            ->set('tokenInput', str_repeat('a', 501))
            ->call('saveConnection')
            ->assertHasErrors('tokenInput')
            ->assertSet('tokenInput', '');

        $this->assertSame('7|segredo-do-token', UpdateSettings::token());
    }

    public function test_link_das_novidades_so_com_https(): void
    {
        UpdateSettings::setLatest(['tag' => 'v0.2.0', 'published_at' => '2026-11-17T10:00:00Z', 'notes_url' => 'javascript:alert(1)', 'compose_url' => 'https://github.com/c']);

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->assertSee('0.2.0')->assertDontSee('Ver novidades')->assertDontSeeHtml('javascript:');
    }

    public function test_fechada_nao_mostra_os_passos_como_aguardando(): void
    {
        SystemUpdate::query()->create(['status' => UpdateStatus::Falhou, 'from_version' => '0.1.0', 'to_version' => '0.2.0', 'message' => 'Falhou no backup.', 'started_at' => now()->subHour(), 'step_at' => now(), 'finished_at' => now()]);

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)
            ->assertSee('Falhou no backup.')
            ->assertDontSee('aguardando');
    }

    public function test_consultar_agora_usa_o_github(): void
    {
        Http::fake(['api.github.com/*' => Http::response(['tag_name' => 'v0.3.0', 'html_url' => 'https://github.com/x', 'published_at' => '2026-11-18T10:00:00Z', 'assets' => [['name' => 'docker-compose.yml', 'browser_download_url' => 'https://github.com/c']]])]);

        Livewire::actingAs(User::factory()->admin()->create())->test(System::class)->call('checkNow')->assertSee('0.3.0');
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_a_tela_abre_com_a_url_do_painel_salva(): void
    {
        Livewire::actingAs($this->admin())->test(System::class)->assertSet('panelUrl', 'https://painel.example');
    }

    public function test_url_do_painel_so_com_espacos_conta_como_vazia(): void
    {
        Livewire::actingAs($this->admin())->test(System::class)->set('panelUrl', '   ')->call('saveConnection')->assertSet('panelUrl', '');

        $this->assertNull(UpdateSettings::panelUrl());
    }

    public function test_salvar_a_conexao_guarda_url_sem_barra_final_e_token_sem_espacos_e_limpa_o_estado_do_teste(): void
    {
        Livewire::actingAs($this->admin())->test(System::class)
            ->set('panelUrl', 'https://novo.example/')
            ->set('tokenInput', '  9|token-novo  ')
            ->set('connectionErrors', ['falhou'])
            ->set('connectionMessage', 'ok')
            ->call('saveConnection')
            ->assertHasNoErrors()
            ->assertSet('panelUrl', 'https://novo.example')
            ->assertSet('connectionErrors', [])
            ->assertSet('connectionMessage', null);

        $this->assertSame('https://novo.example', UpdateSettings::panelUrl());
        $this->assertSame('9|token-novo', UpdateSettings::token());
    }

    public function test_url_vazia_apaga_a_url_e_token_vazio_mantem_o_token(): void
    {
        Livewire::actingAs($this->admin())->test(System::class)->set('panelUrl', '')->call('saveConnection')->assertHasNoErrors()->assertSet('panelUrl', '');

        $this->assertNull(UpdateSettings::panelUrl());
        $this->assertSame('7|segredo-do-token', UpdateSettings::token());
    }

    /** @return array<string, array{string, bool}> */
    public static function urlsDoPainel(): array
    {
        return [
            'https no limite de 255' => ['https://x.example/'.str_repeat('a', 237), true],
            'https com 256' => ['https://x.example/'.str_repeat('a', 238), false],
            'http' => ['http://x.example', false],
            'sem esquema' => ['x.example', false],
            'espaco nas pontas' => [' https://x.example ', false],
        ];
    }

    #[DataProvider('urlsDoPainel')]
    public function test_a_url_do_painel_e_validada(string $url, bool $valid): void
    {
        $page = Livewire::actingAs($this->admin())->test(System::class)->set('panelUrl', $url)->call('saveConnection');

        if ($valid) {
            $page->assertHasNoErrors();
            $this->assertNotNull(UpdateSettings::panelUrl());

            return;
        }

        $page->assertHasErrors('panelUrl');
        $this->assertSame('https://painel.example', UpdateSettings::panelUrl());
    }

    public function test_url_sem_https_mostra_a_mensagem_em_portugues(): void
    {
        $page = Livewire::actingAs($this->admin())->test(System::class)->set('panelUrl', 'http://x.example')->call('saveConnection');

        $this->assertSame('Informe a URL completa do painel, com https://.', $page->errors()->first('panelUrl'));
    }

    public function test_remover_o_token_limpa_o_que_estava_na_tela(): void
    {
        Livewire::actingAs($this->admin())->test(System::class)
            ->set('tokenInput', '9|digitando')
            ->set('connectionErrors', ['falhou'])
            ->set('connectionMessage', 'ok')
            ->call('removeToken')
            ->assertSet('tokenInput', '')
            ->assertSet('connectionErrors', [])
            ->assertSet('connectionMessage', null);
    }

    public function test_abrir_a_confirmacao_limpa_a_palavra_digitada_antes(): void
    {
        Livewire::actingAs($this->admin())->test(System::class)
            ->set('confirm', 'ATUALIZAR')
            ->set('problem', 'antigo')
            ->call('askUpdate')
            ->assertSet('confirm', '')
            ->assertSet('problem', null)
            ->assertSet('confirming', true);
    }

    public function test_cancelar_a_atualizacao_limpa_a_confirmacao(): void
    {
        Livewire::actingAs($this->admin())->test(System::class)
            ->set('confirming', true)
            ->set('confirm', 'ATUALIZAR')
            ->set('problem', 'x')
            ->set('composeEdited', true)
            ->call('cancelUpdate')
            ->assertSet('confirming', false)
            ->assertSet('confirm', '')
            ->assertSet('problem', null)
            ->assertSet('composeEdited', false);
    }

    public function test_atualizar_com_sucesso_fecha_a_confirmacao_e_recusada_mantem_aberta(): void
    {
        Queue::fake();
        $page = Livewire::actingAs($this->admin())->test(System::class)->set('confirming', true)->set('confirm', 'errada')->call('update');

        $page->assertSet('confirming', true)->assertSet('confirm', 'errada');

        $page->set('confirm', 'ATUALIZAR')->call('update')->assertSet('confirming', false)->assertSet('confirm', '')->assertSet('problem', null);
    }
}
