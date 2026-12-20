<?php

namespace Tests\Feature\Livewire;

use App\Enums\SectorStatus;
use App\Livewire\Automation\Index;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Bot\DefaultWorkflow;
use App\Services\Bot\WorkflowPublisher;
use App\Services\Bot\WorkflowTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_map;
use function array_values;
use function range;
use function str_repeat;

class AutomationIndexTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->supervisor()->create();
    }

    private function page(): Testable
    {
        return Livewire::actingAs($this->user)->test(Index::class);
    }

    private function published(string $name = 'Fluxo A'): Workflow
    {
        $publisher = app(WorkflowPublisher::class);
        $workflow = $publisher->create($name, $this->user, template: WorkflowTemplates::STANDARD);
        $publisher->publish($workflow, $this->user);

        return $workflow;
    }

    public function test_so_supervisor_e_admin_entram(): void
    {
        $this->actingAs(User::factory()->create())->get('/automacao')->assertForbidden();
        $this->actingAs($this->user)->get('/automacao')->assertOk()->assertSee('Automação');
    }

    /** Decisão 30: abaixo de 1024 px a página é só o aviso e o caminho para a Fila (o CSS esconde o resto; o servidor serve a página igual). */
    #[DataProvider('paginasDaAutomacao')]
    public function test_pagina_da_automacao_traz_o_aviso_e_o_botao_para_a_fila(string $rota): void
    {
        $workflow = $this->published();
        $url = $rota === 'automacao' ? route($rota) : route($rota, $workflow);

        $this->actingAs($this->user)->get($url)
            ->assertOk()
            ->assertSee('A Automação abre só no computador')
            ->assertSee('href="'.route('inbox').'"', false);
    }

    /** @return array<string, array{string}> */
    public static function paginasDaAutomacao(): array
    {
        return ['lista' => ['automacao'], 'editor' => ['automacao.editar']];
    }

    public function test_cria_automacao_vazia_e_do_modelo(): void
    {
        $this->page()->set('newName', 'Triagem')->set('template', 'em_branco')->call('create')->assertHasNoErrors();
        $this->page()->set('newName', 'Do modelo')->set('template', 'padrao')->call('create');

        $this->assertSame(['Do modelo', 'Triagem'], Workflow::query()->orderBy('name')->pluck('name')->all());
        $this->assertCount(8, Workflow::query()->where('name', 'Do modelo')->firstOrFail()->draft['nodes']);
        $this->assertCount(1, Workflow::query()->where('name', 'Triagem')->firstOrFail()->draft['nodes']);
    }

    public function test_criar_de_modelo_com_setor_faltando_avisa_quais(): void
    {
        Sector::factory()->create(['name' => 'Vendas']);

        $this->page()->set('newName', 'Distribuição')->set('template', 'distribuidora')->call('create')
            ->assertHasNoErrors()
            ->assertSet('notice', 'Criado. Estes setores do modelo não existem aqui: Financeiro, SAC. Escolha o setor nos blocos Transferir.');

        $this->assertSame(1, Workflow::query()->where('name', 'Distribuição')->count());
    }

    public function test_abrir_nova_automacao_limpa_o_aviso_da_criacao_anterior(): void
    {
        $this->page()->set('newName', 'Distribuição')->set('template', 'distribuidora')->call('create')
            ->assertSet('notice', 'Criado. Estes setores do modelo não existem aqui: Vendas, Financeiro, SAC. Escolha o setor nos blocos Transferir.')
            ->call('$set', 'showNew', true)
            ->assertSet('notice', null);
    }

    public function test_criar_com_todos_os_setores_nao_avisa(): void
    {
        foreach (['Vendas', 'Financeiro', 'SAC'] as $name) {
            Sector::factory()->create(['name' => $name]);
        }

        $this->page()->set('newName', 'Distribuição')->set('template', 'distribuidora')->call('create')->assertSet('notice', null);
    }

    public function test_nova_automacao_lista_os_modelos_e_cria_o_escolhido(): void
    {
        $page = $this->page()->call('$set', 'showNew', true)->assertSet('template', 'padrao');

        $page->set('newName', 'Antigo')->set('template', 'horario')->call('create')->assertHasErrors(['template']);

        $this->assertSame(0, Workflow::query()->where('name', 'Antigo')->count());
    }

    public function test_card_mostra_resumo_do_rascunho(): void
    {
        $publisher = app(WorkflowPublisher::class);
        $publisher->create('Padrão', $this->user, template: 'padrao');
        $publisher->create('Outro padrão', $this->user, template: 'padrao');
        [$s3, $s4] = Sector::factory()->count(2)->create();
        Workflow::factory()->create(['name' => 'Fixos', 'draft' => ['nodes' => [
            ['id' => 'a', 'type' => 'transferir', 'x' => 0, 'y' => 0, 'data' => ['setor_id' => $s3->id]],
            ['id' => 'b', 'type' => 'transferir', 'x' => 0, 'y' => 0, 'data' => ['setor_id' => $s3->id]],
            ['id' => 'c', 'type' => 'transferir', 'x' => 0, 'y' => 0, 'data' => ['setor_id' => $s4->id]],
        ], 'edges' => []]]);

        $summaries = $this->summaries();

        $this->assertSame(['nodes' => 3, 'sectors' => 2], $summaries[Workflow::query()->where('name', 'Fixos')->value('id')]);
        $this->assertSame(['nodes' => 8, 'sectors' => 2], $summaries[Workflow::query()->where('name', 'Padrão')->value('id')]);
        $this->assertSame(['nodes' => 8, 'sectors' => 2], $summaries[Workflow::query()->where('name', 'Outro padrão')->value('id')]);
    }

    /** @return array<int, array{nodes: int, sectors: int}> resumo do rascunho por workflow, como o card recebe */
    private function summaries(): array
    {
        return $this->page()->viewData('summaries')->all();
    }

    /** @param  list<int|string>  $fixed */
    private function flowWithMenu(string $name, array $fixed): void
    {
        $nodes = [['id' => 'm', 'type' => 'menu_setores', 'x' => 0, 'y' => 0, 'data' => []]];
        foreach ($fixed as $i => $id) {
            $nodes[] = ['id' => "t$i", 'type' => 'transferir', 'x' => 0, 'y' => 0, 'data' => ['setor_id' => $id]];
        }
        Workflow::factory()->create(['name' => $name, 'draft' => ['nodes' => $nodes, 'edges' => []]]);
    }

    public function test_menu_de_setores_conta_os_setores_que_o_menu_mostra(): void
    {
        $sectors = Sector::factory()->count(5)->create();
        $this->flowWithMenu('Menu', [$sectors[0]->id]);

        $this->assertSame(5, array_values($this->summaries())[0]['sectors']);
    }

    public function test_setor_fora_do_menu_em_transferir_soma_uma_vez(): void
    {
        Sector::factory()->count(2)->create();
        $hidden = Sector::factory()->create(['status' => SectorStatus::FORA_DO_MENU]);
        $this->flowWithMenu('Menu', [$hidden->id]);

        $this->assertSame(3, array_values($this->summaries())[0]['sectors']);
    }

    public function test_sem_menu_de_setores_conta_so_os_fixos(): void
    {
        Sector::factory()->count(3)->create();
        $id = Sector::query()->firstOrFail()->id;
        $node = fn (string $i): array => ['id' => $i, 'type' => 'transferir', 'x' => 0, 'y' => 0, 'data' => ['setor_id' => $id]];
        Workflow::factory()->create(['name' => 'Fixos', 'draft' => ['nodes' => [$node('a'), $node('b')], 'edges' => []]]);

        $this->assertSame(1, array_values($this->summaries())[0]['sectors']);
    }

    public function test_setor_id_string_no_rascunho_conta_uma_vez(): void
    {
        $sector = Sector::factory()->create();
        $this->flowWithMenu('Menu', [(string) $sector->id]);

        $this->assertSame(1, array_values($this->summaries())[0]['sectors']);
    }

    public function test_setor_id_que_nao_e_inteiro_nao_conta(): void
    {
        $sector = Sector::factory()->create();
        $other = Sector::factory()->create();
        Sector::factory()->create(['id' => 1000]);
        // "B.0" e "1e3" valem outros setores se forem lidos como número; só o inteiro (ou seu texto) conta.
        $this->flowWithMenu('Fixos', []);
        Workflow::query()->where('name', 'Fixos')->update(['draft' => ['nodes' => array_map(
            fn (mixed $id, int $i): array => ['id' => "t$i", 'type' => 'transferir', 'x' => 0, 'y' => 0, 'data' => ['setor_id' => $id]],
            [$sector->id, (string) $sector->id, "{$other->id}.0", '1e3', null],
            range(0, 4),
        ), 'edges' => []]]);

        $this->assertSame(1, array_values($this->summaries())[0]['sectors']);
    }

    public function test_setor_desativado_ou_apagado_nao_conta_no_menu(): void
    {
        Sector::factory()->create();
        Sector::factory()->create(['status' => SectorStatus::DESATIVADO]);
        Sector::factory()->create()->delete();
        $this->flowWithMenu('Menu', []);

        $this->assertSame(1, array_values($this->summaries())[0]['sectors']);
    }

    public function test_setor_fixo_apagado_nao_conta(): void
    {
        $sector = Sector::factory()->create();
        $sector->delete();
        $node = ['id' => 'a', 'type' => 'transferir', 'x' => 0, 'y' => 0, 'data' => ['setor_id' => $sector->id]];
        Workflow::factory()->create(['name' => 'Fixos', 'draft' => ['nodes' => [$node], 'edges' => []]]);

        $this->assertSame(['nodes' => 1, 'sectors' => 0], array_values($this->summaries())[0]);
    }

    public function test_rascunho_sem_lista_de_blocos_aparece_vazio(): void
    {
        Workflow::factory()->create(['draft' => ['nodes' => 'texto']]);

        $this->assertSame(['nodes' => 0, 'sectors' => 0], array_values($this->summaries())[0]);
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
    public function test_estado_do_cartao_vem_das_versoes_e_dos_canais(string $cenario, string $esperado): void
    {
        $workflow = $cenario === 'nunca' ? Workflow::factory()->create() : $this->published();
        if ($cenario === 'ligado') {
            Channel::factory()->create(['workflow_id' => $workflow->id]);
        }

        $this->assertSame($esperado, $this->page()->viewData('states')[$workflow->id]);
    }

    public function test_gatilho_cita_os_canais_ligados_a_automacao(): void
    {
        $workflow = $this->published();
        Channel::factory()->create(['name' => 'Vendas', 'waha_session' => 'vendas', 'workflow_id' => $workflow->id]);
        Channel::factory()->create(['name' => 'Suporte', 'waha_session' => 'suporte', 'workflow_id' => $workflow->id]);
        Channel::factory()->create(['name' => 'Outro', 'waha_session' => 'outro']);

        $this->assertSame('Toda conversa nova no WhatsApp Suporte e Vendas', $this->page()->viewData('triggers')[$workflow->id]);
    }

    public function test_criar_limpa_o_formulario_e_apara_o_nome_antes_de_conferir_o_tamanho(): void
    {
        $nome = str_repeat('a', 120);

        $this->page()->set('showNew', true)->set('newName', "  $nome  ")->set('template', 'em_branco')->call('create')
            ->assertHasNoErrors()
            ->assertSet('showNew', false)
            ->assertSet('newName', '')
            ->assertSet('template', WorkflowTemplates::STANDARD);

        $this->assertSame([$nome], Workflow::query()->pluck('name')->all());
    }

    /** @return array<string, array{string, string, string, string}> campo, valor, regra, texto na tela */
    public static function entradasInvalidas(): array
    {
        return [
            'nome vazio' => ['newName', '   ', 'required', 'Dê um nome à automação.'],
            'nome com 121 caracteres' => ['newName', str_repeat('a', 121), 'max', 'O nome pode ter até 120 caracteres.'],
            'modelo vazio' => ['template', '', 'required', 'Escolha um dos modelos da lista.'],
            'modelo fora da lista' => ['template', 'nao-existe', 'in', 'Escolha um dos modelos da lista.'],
        ];
    }

    #[DataProvider('entradasInvalidas')]
    public function test_entrada_invalida_nao_cria_e_mostra_o_texto_do_campo(string $campo, string $valor, string $regra, string $texto): void
    {
        $page = $this->page()->set('newName', 'Triagem')->set($campo, $valor)->call('create')->assertHasErrors([$campo => $regra]);

        $this->assertSame($texto, $page->errors()->first($campo));
        $this->assertSame(0, Workflow::query()->count());
    }

    public function test_abrir_a_lista_de_versoes_alterna_entre_automacoes_e_fecha_no_segundo_clique(): void
    {
        $this->page()->call('toggle', 7)->assertSet('expanded', 7)->call('toggle', 9)->assertSet('expanded', 9)->call('toggle', 9)->assertSet('expanded', null);
    }

    public function test_lista_traz_as_versoes_da_mais_nova_para_a_mais_antiga_com_id_e_quem_publicou(): void
    {
        $workflow = $this->published();
        $publisher = app(WorkflowPublisher::class);
        $moved = DefaultWorkflow::graph();
        $moved['nodes'][0]['x'] += 40;
        $publisher->saveDraft($workflow, $moved, $this->user);
        $publisher->publish($workflow->refresh(), $this->user);

        $versions = $this->page()->viewData('workflows')->firstWhere('id', $workflow->id)?->versions;

        $this->assertSame([2, 1], $versions?->pluck('number')->all());
        $this->assertSame($workflow->versions()->pluck('id')->sortDesc()->values()->all(), $versions?->pluck('id')->all());
        $this->assertTrue($versions?->every(fn (WorkflowVersion $version): bool => $version->relationLoaded('publisher')));
    }

    public function test_nome_e_obrigatorio(): void
    {
        $this->page()->set('newName', '  ')->call('create')->assertHasErrors(['newName' => 'required']);
    }

    public function test_duplica_e_apaga(): void
    {
        $workflow = Workflow::factory()->create(['name' => 'Original']);

        $this->page()->call('duplicate', $workflow->id)->call('delete', $workflow->id);

        $this->assertSame(['Original (cópia)'], Workflow::query()->pluck('name')->all());
    }

    public function test_ativar_e_desativar_por_canal_e_apagar_em_uso_mostra_erro(): void
    {
        $workflow = $this->published();
        $channel = Channel::factory()->create();

        $page = $this->page()->call('activate', $workflow->id, $channel->id);
        $this->assertSame($workflow->id, $channel->fresh()?->workflow_id);

        $page->call('delete', $workflow->id)->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['slots']['text'] ?? null) === 'Desative a automação nos canais antes de apagar.');
        $this->assertNotNull(Workflow::query()->find($workflow->id));

        $page->call('deactivate', $channel->id);
        $this->assertNull($channel->fresh()?->workflow_id);
    }

    public function test_ativar_sem_versao_publicada_mostra_o_motivo(): void
    {
        $workflow = Workflow::factory()->create();
        $channel = Channel::factory()->create();

        $this->page()->call('activate', $workflow->id, $channel->id)->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['slots']['text'] ?? null) === 'Publique a automação antes de ativá-la em um canal.');

        $this->assertNull($channel->fresh()?->workflow_id);
    }

    public function test_modelo_fora_da_lista_nao_cria_e_aponta_o_erro_no_modelo(): void
    {
        $this->page()->set('newName', 'Teste')->set('template', 'nao-existe')->call('create')->assertHasErrors('template');

        $this->assertSame(0, Workflow::query()->count());
    }

    public function test_lista_versoes_com_quem_publicou_e_restaura_no_rascunho(): void
    {
        $workflow = $this->published();
        $first = $workflow->latestVersion();
        app(WorkflowPublisher::class)->saveDraft($workflow, ['nodes' => [], 'edges' => []], $this->user);

        $page = $this->page()->call('toggle', $workflow->id)->assertSet('expanded', $workflow->id);
        $listed = $page->viewData('workflows')->firstWhere('id', $workflow->id)?->versions->first();
        $this->assertSame(1, $listed?->number);
        $this->assertSame($this->user->name, $listed?->publisher?->name);
        $page->call('restore', $workflow->id, $first?->id);

        $this->assertCount(8, $workflow->fresh()?->draft['nodes']);
    }
}
