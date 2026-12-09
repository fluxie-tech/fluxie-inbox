<?php

namespace Tests\Feature\Livewire;

use App\Enums\UserRole;
use App\Livewire\Automation\Editor;
use App\Models\User;
use App\Models\Workflow;
use App\Services\Bot\DefaultWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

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
        $editor = Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Editor::class, ['workflow' => $workflow]);

        // O JS lê o retorno da ação (`result.saved`), não a propriedade.
        $editor->call($acao, ['nodes' => [['id' => 'x', 'type' => 'desconhecido']], 'edges' => []])->assertReturned(fn (mixed $r): bool => is_array($r) && ! ($r['saved'] ?? false));
        $editor->call($acao, DefaultWorkflow::graph())->assertReturned(fn (mixed $r): bool => is_array($r) && ($r['saved'] ?? false) === true);
    }
}
