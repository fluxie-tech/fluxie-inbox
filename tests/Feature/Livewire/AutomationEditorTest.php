<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Automation\Editor;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Bot\BotMessages;
use App\Services\Bot\DefaultWorkflow;
use App\Services\Bot\EditorConfig;
use App\Services\Bot\Vars;
use App\Services\Bot\WorkflowPublisher;
use App\Services\Bot\WorkflowTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_column;
use function array_keys;
use function str_repeat;

class AutomationEditorTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Workflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->supervisor()->create();
        $this->workflow = app(WorkflowPublisher::class)->create('Triagem', $this->user, template: WorkflowTemplates::STANDARD);
    }

    public function test_so_supervisor_e_admin_abrem_o_editor(): void
    {
        $url = '/automacao/'.$this->workflow->id;

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs($this->user)->get($url)->assertOk()->assertSee('Triagem');
    }

    /** @return array<string, array{string, string}> */
    public static function estados(): array
    {
        return [
            'nunca publicado' => ['nunca', 'Rascunho'],
            'publicado sem canal' => ['publicado', 'Publicado'],
            'publicado e ligado a um canal' => ['ligado', 'Ativo'],
        ];
    }

    #[DataProvider('estados')]
    public function test_editor_entrega_o_estado_da_automacao_igual_ao_da_lista(string $cenario, string $esperado): void
    {
        if ($cenario !== 'nunca') {
            app(WorkflowPublisher::class)->publish($this->workflow, $this->user);
        }
        if ($cenario === 'ligado') {
            Channel::factory()->create(['workflow_id' => $this->workflow->id]);
        }

        $page = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow]);

        $this->assertSame($esperado, $page->viewData('config')['state']);
    }

    /** @return array<string, array{bool, bool, bool}> publicou, alterou o rascunho depois, esperado */
    public static function rascunhosDivergentes(): array
    {
        return [
            'nunca publicado' => [false, true, false],
            'publicado e rascunho igual' => [true, false, false],
            'publicado e rascunho alterado depois' => [true, true, true],
        ];
    }

    #[DataProvider('rascunhosDivergentes')]
    public function test_editor_diz_se_o_rascunho_salvo_difere_da_versao_publicada(bool $publicou, bool $alterou, bool $esperado): void
    {
        if ($publicou) {
            app(WorkflowPublisher::class)->publish($this->workflow, $this->user);
        }
        if ($alterou) {
            app(WorkflowPublisher::class)->saveDraft($this->workflow, DefaultWorkflow::blank(), $this->user);
        }

        $page = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow->fresh()]);

        $this->assertSame($esperado, $page->viewData('config')['unpublished']);
    }

    public function test_salvar_e_publicar_devolvem_se_o_rascunho_difere_da_versao_publicada(): void
    {
        app(WorkflowPublisher::class)->publish($this->workflow, $this->user);
        $page = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow->fresh()]);

        $movido = DefaultWorkflow::graph();
        $movido['nodes'][0]['x'] += 40;

        $page->call('saveDraft', $movido);
        $this->assertTrue($page->get('result')['unpublished']);

        $page->call('publish', $movido);
        $this->assertFalse($page->get('result')['unpublished']);
    }

    public function test_editor_entrega_a_configuracao_do_canvas_junto_com_o_estado(): void
    {
        $page = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow]);

        $this->assertEquals([...app(EditorConfig::class)->for($this->workflow), 'state' => 'Rascunho', 'unpublished' => false], $page->viewData('config'));
    }

    public function test_editor_entrega_as_variaveis_embutidas_para_o_botao_inserir_variavel(): void
    {
        $this->assertSame(array_keys(Vars::BUILTIN), array_column(app(EditorConfig::class)->for($this->workflow)['variables'], 'key'));
    }

    public function test_editor_entrega_so_as_pessoas_ativas_para_atribuir(): void
    {
        $inactive = User::factory()->create(['active' => false, 'name' => 'Zé Inativo']);

        $names = array_column(app(EditorConfig::class)->for($this->workflow)['users'], 'name');

        $this->assertContains($this->user->name, $names);
        $this->assertNotContains($inactive->name, $names);
    }

    public function test_editor_entrega_as_etiquetas_com_o_escopo(): void
    {
        Tag::factory()->contato()->create(['name' => 'Revenda']);
        Tag::factory()->create(['name' => 'Orçamento']);

        $tags = collect(app(EditorConfig::class)->for($this->workflow)['tags'])->pluck('scope', 'name')->all();

        $this->assertSame('contato', $tags['Revenda']);
        $this->assertSame('conversa', $tags['Orçamento']);
    }

    public function test_editor_entrega_a_configuracao_completa(): void
    {
        $suporte = Sector::factory()->create(['name' => 'Suporte', 'menu_order' => 1]);
        $vendas = Sector::factory()->create(['name' => 'Vendas', 'menu_order' => 2]);
        $this->user->update(['name' => 'Bia']);
        $ana = User::factory()->create(['name' => 'Ana', 'active' => true]);
        $revenda = Tag::factory()->contato()->create(['name' => 'Revenda']);
        $orcamento = Tag::factory()->create(['name' => 'Orçamento']);
        $autor = User::factory()->create(['name' => 'Carla']);
        $v1 = WorkflowVersion::factory()->create(['workflow_id' => $this->workflow->id, 'number' => 1, 'published_by' => $autor->id, 'published_at' => '2026-03-05 15:30:00']);
        $v2 = WorkflowVersion::factory()->create(['workflow_id' => $this->workflow->id, 'number' => 2, 'published_by' => null, 'published_at' => '2026-03-06 12:00:00']);

        $config = app(EditorConfig::class)->for($this->workflow);

        $this->assertSame($this->workflow->draft, $config['graph']);
        $this->assertSame([['id' => $suporte->id, 'name' => 'Suporte'], ['id' => $vendas->id, 'name' => 'Vendas']], $config['sectors']);
        $this->assertSame([['id' => $ana->id, 'name' => 'Ana'], ['id' => $this->user->id, 'name' => 'Bia'], ['id' => $autor->id, 'name' => 'Carla']], $config['users']);
        $this->assertSame([
            $orcamento->id => ['name' => 'Orçamento', 'scope' => 'conversa', 'label' => 'Orçamento (da conversa)'],
            $revenda->id => ['name' => 'Revenda', 'scope' => 'contato', 'label' => 'Revenda (do contato)'],
        ], collect($config['tags'])->mapWithKeys(fn (array $t): array => [$t['id'] => ['name' => $t['name'], 'scope' => $t['scope'], 'label' => $t['label']]])->all());
        $this->assertSame([
            ['id' => $v2->id, 'number' => 2, 'at' => '06/03/2026 09:00', 'by' => 'usuário removido'],
            ['id' => $v1->id, 'number' => 1, 'at' => '05/03/2026 12:30', 'by' => 'Carla'],
        ], $config['versions']);
        $this->assertSame(BotMessages::KEYS, array_column($config['messages'], 'key'));
        $this->assertSame(BotMessages::DEFAULTS['rodape_sair'], collect($config['messages'])->firstWhere('key', 'rodape_sair')['default']);
        $this->assertSame('Aviso ao entregar à fila (com setor)', collect($config['messages'])->firstWhere('key', 'encaminhamento_setor')['label']);
    }

    public function test_publicar_recusa_atribuir_a_pessoa_inativa(): void
    {
        $inactive = User::factory()->create(['active' => false]);
        $graph = DefaultWorkflow::blank();
        $graph['nodes'][] = ['id' => 't', 'type' => 'transferir', 'x' => 200, 'y' => 0, 'data' => ['atribuir_a' => $inactive->id]];
        $graph['edges'][] = ['from' => 'inicio', 'port' => 'out', 'to' => 't'];

        $result = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow])->call('publish', $graph)->get('result');

        $this->assertFalse($result['ok']);
        $this->assertContains("t: a pessoa {$inactive->id} não existe ou está inativa.", $result['errors']);
    }

    public function test_salvar_rascunho_grava_o_grafo(): void
    {
        $graph = DefaultWorkflow::blank();
        $graph['nodes'][] = ['id' => 'm', 'type' => 'mensagem', 'x' => 200, 'y' => 0, 'data' => ['texto' => 'Novo']];

        Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow])
            ->call('saveDraft', $graph)
            ->assertHasNoErrors();

        $this->assertSame('Novo', $this->workflow->fresh()?->draft['nodes'][1]['data']['texto']);
        $this->assertSame($this->user->id, $this->workflow->fresh()?->updated_by);
    }

    public function test_grafo_com_tipo_desconhecido_ou_grande_demais_e_recusado(): void
    {
        $bad = DefaultWorkflow::blank();
        $bad['nodes'][] = ['id' => 'x', 'type' => 'magia', 'x' => 0, 'y' => 0, 'data' => []];

        $page = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow])
            ->call('saveDraft', $bad)
            ->assertHasErrors('graph');

        $big = DefaultWorkflow::blank();
        for ($i = 0; $i < 301; $i++) {
            $big['nodes'][] = ['id' => 'n'.$i, 'type' => 'mensagem', 'x' => 0, 'y' => 0, 'data' => ['texto' => 'x']];
        }
        $page->call('saveDraft', $big)->assertHasErrors('graph');

        $this->assertCount(8, $this->workflow->fresh()?->draft['nodes'], 'o rascunho anterior fica intacto');
    }

    public function test_publicar_grafo_invalido_devolve_os_erros_e_nao_cria_versao(): void
    {
        $page = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow])
            ->call('publish', DefaultWorkflow::blank());

        $result = $page->get('result');
        $this->assertFalse($result['ok']);
        $this->assertNotEmpty($result['errors']);
        $this->assertSame(0, $this->workflow->versions()->count());
    }

    public function test_publicar_grafo_valido_cria_a_versao(): void
    {
        $page = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow])
            ->call('publish', DefaultWorkflow::graph());

        $this->assertTrue($page->get('result')['ok']);
        $this->assertSame(1, $page->get('result')['version']);
        $this->assertSame(1, $this->workflow->versions()->count());
    }

    public function test_validar_lista_os_erros_do_rascunho_enviado(): void
    {
        $page = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow])
            ->call('validateDraft', DefaultWorkflow::blank());

        $this->assertNotEmpty($page->get('result')['errors']);
    }

    public function test_revalidar_lista_os_erros_do_grafo_sem_gravar_o_rascunho(): void
    {
        $antes = $this->workflow->fresh()?->draft;

        $page = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow])
            ->call('checkDraft', DefaultWorkflow::blank());

        $this->assertNotEmpty($page->get('result')['errors']);
        $this->assertSame($antes, $this->workflow->fresh()?->draft);
    }

    public function test_restaurar_versao_devolve_o_grafo_dela_ao_rascunho(): void
    {
        $publisher = app(WorkflowPublisher::class);
        $first = $publisher->publish($this->workflow, $this->user);
        $publisher->saveDraft($this->workflow, DefaultWorkflow::blank(), $this->user);

        $page = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow])
            ->call('restore', $first->id);

        $this->assertCount(8, $this->workflow->fresh()?->draft['nodes']);
        $this->assertCount(8, $page->get('result')['graph']['nodes']);
    }

    public function test_salvar_rascunho_guarda_as_mensagens(): void
    {
        $graph = [...DefaultWorkflow::blank(), 'settings' => ['mensagens' => ['opcao_invalida' => 'Tente de novo', 'rodape_sair' => '']]];

        Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow])
            ->call('saveDraft', $graph)
            ->assertHasNoErrors();

        $this->assertEquals(['opcao_invalida' => 'Tente de novo', 'rodape_sair' => ''], $this->workflow->fresh()?->draft['settings']['mensagens']);
    }

    /** @return array<string, array{mixed}> */
    public static function badSettings(): array
    {
        return [
            'settings que nao e lista' => ['texto'],
            'mensagens que nao e lista' => [['mensagens' => 'texto']],
            'chave desconhecida' => [['mensagens' => ['magia' => 'x']]],
            'valor que nao e texto' => [['mensagens' => ['opcao_invalida' => 5]]],
            'texto grande demais' => [['mensagens' => ['opcao_invalida' => str_repeat('a', 1001)]]],
        ];
    }

    #[DataProvider('badSettings')]
    public function test_mensagens_invalidas_sao_recusadas_e_nada_e_gravado(mixed $settings): void
    {
        $before = $this->workflow->fresh()?->draft;

        Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow])
            ->call('saveDraft', [...DefaultWorkflow::blank(), 'settings' => $settings])
            ->assertHasErrors('graph');

        $this->assertSame($before, $this->workflow->fresh()?->draft);
    }

    public function test_restaurar_traz_as_mensagens_da_versao(): void
    {
        $publisher = app(WorkflowPublisher::class);
        $publisher->saveDraft($this->workflow, [...DefaultWorkflow::graph(), 'settings' => ['mensagens' => ['opcao_invalida' => 'Da versão']]], $this->user);
        $version = $publisher->publish($this->workflow->fresh() ?? $this->workflow, $this->user);
        $publisher->saveDraft($this->workflow, DefaultWorkflow::graph(), $this->user);

        $page = Livewire::actingAs($this->user)->test(Editor::class, ['workflow' => $this->workflow])->call('restore', $version->id);

        $this->assertSame('Da versão', $page->get('result')['graph']['settings']['mensagens']['opcao_invalida']);
    }

    public function test_atendente_nao_abre_o_editor(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(Editor::class, ['workflow' => $this->workflow])
            ->assertForbidden();
    }
}
