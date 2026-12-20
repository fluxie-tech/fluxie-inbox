<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Automation\Editor;
use App\Models\User;
use App\Models\Workflow;
use App\Services\Bot\DefaultWorkflow;
use App\Services\Bot\EditorConfig;
use App\Services\Bot\WorkflowPublisher;
use App\Services\Bot\WorkflowTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function count;
use function is_array;

/** O editor só tira o aviso de "alterações não salvas" quando o servidor de fato gravou o rascunho (`saved`). */
class AutomationEditorSaveTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function acoes(): array
    {
        return ['salvar' => ['saveDraft'], 'validar' => ['validateDraft'], 'publicar' => ['publish']];
    }

    #[DataProvider('acoes')]
    public function test_grafo_recusado_nao_conta_como_salvo_e_aceito_conta(string $acao): void
    {
        $workflow = Workflow::factory()->create();
        $editor = Livewire::actingAs(User::factory()->supervisor()->create())->test(Editor::class, ['workflow' => $workflow]);

        // O JS lê o retorno da ação (`result.saved`), não a propriedade.
        $editor->call($acao, ['nodes' => [['id' => 'x', 'type' => 'desconhecido']], 'edges' => []])->assertReturned(fn (mixed $r): bool => is_array($r) && ! ($r['saved'] ?? false));
        $editor->call($acao, DefaultWorkflow::graph())->assertReturned(fn (mixed $r): bool => is_array($r) && ($r['saved'] ?? false) === true);
    }

    /** O JS lê estes campos do retorno de cada ação: nenhum pode faltar nem mudar de valor. */
    public function test_cada_acao_devolve_ao_navegador_os_campos_que_ele_le(): void
    {
        $user = User::factory()->supervisor()->create();
        $publisher = app(WorkflowPublisher::class);
        $workflow = $publisher->create('Triagem', $user, template: WorkflowTemplates::STANDARD);
        $publisher->publish($workflow, $user);
        $editor = Livewire::actingAs($user)->test(Editor::class, ['workflow' => $workflow]);
        $moved = DefaultWorkflow::graph();
        $moved['nodes'][0]['x'] += 40;
        $invalid = ['nodes' => [['id' => 'i', 'type' => 'inicio', 'x' => 0, 'y' => 0, 'data' => []]], 'edges' => []];

        $editor->call('saveDraft', $moved)->assertReturned(fn (mixed $r): bool => $r == ['ok' => true, 'saved' => true, 'unpublished' => true]);
        $editor->call('validateDraft', $moved)->assertReturned(fn (mixed $r): bool => $r == ['ok' => true, 'saved' => true, 'unpublished' => true, 'errors' => $publisher->check($workflow->refresh())]);
        $editor->call('publish', $invalid)->assertReturned(fn (mixed $r): bool => $r == ['ok' => false, 'saved' => true, 'unpublished' => true, 'errors' => $publisher->checkGraph($invalid)]);

        $editor->call('publish', $moved)->assertReturned(fn (mixed $r): bool => $r == [
            'ok' => true, 'saved' => true, 'unpublished' => false, 'version' => 2, 'versions' => app(EditorConfig::class)->versions($workflow->refresh()),
        ]);

        $first = $workflow->versions()->where('number', 1)->firstOrFail();
        $editor->call('restore', $first->id)->assertReturned(fn (mixed $r): bool => $r == [
            'ok' => true, 'graph' => $workflow->refresh()->draft, 'unpublished' => $workflow->hasUnpublishedChanges(),
        ]);
    }

    public function test_checar_recusa_grafo_malformado_sem_gravar_e_lista_os_erros_do_aceito(): void
    {
        $workflow = Workflow::factory()->create();
        $draft = $workflow->draft;
        $editor = Livewire::actingAs(User::factory()->supervisor()->create())->test(Editor::class, ['workflow' => $workflow]);

        $editor->call('checkDraft', ['nodes' => [['id' => 'x', 'type' => 'desconhecido']], 'edges' => []])
            ->assertHasErrors('graph')
            ->assertReturned(fn (mixed $r): bool => is_array($r) && $r['ok'] === false && count($r['errors']) === 1);
        $editor->call('checkDraft', DefaultWorkflow::graph())
            ->assertHasNoErrors()
            ->assertReturned(fn (mixed $r): bool => is_array($r) && $r['ok'] === true && is_array($r['errors']));

        $this->assertEquals($draft, $workflow->refresh()->draft, 'checar não grava');
    }
}
