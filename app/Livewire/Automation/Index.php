<?php

namespace App\Livewire\Automation;

use App\Models\Channel;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Bot\WorkflowCards;
use App\Services\Bot\WorkflowPublisher;
use App\Services\Bot\WorkflowTemplates;
use Closure;
use DomainException;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

use function array_column;
use function assert;
use function implode;
use function trim;

#[Title('Automação')]
class Index extends Component
{
    /** Quanto o aviso de recusa fica na tela (ms): ajuste fino de leitura. */
    private const WARNING_TOAST_MS = 8000;

    public bool $showNew = false;

    public string $newName = '';

    public string $template = WorkflowTemplates::STANDARD;

    /** O workflow com a lista de versões aberta. */
    public ?int $expanded = null;

    /** Aviso depois de criar de um modelo: os setores que ele cita e esta instalação não tem. */
    public ?string $notice = null;

    public function mount(): void
    {
        $this->authorize('supervisor');
    }

    /** O aviso é da criação que acabou de acontecer: abrir o formulário de novo o dispensa. */
    public function updatedShowNew(bool $open): void
    {
        if ($open) {
            $this->notice = null;
        }
    }

    public function create(WorkflowPublisher $publisher): void
    {
        $this->authorize('supervisor');

        $this->newName = trim($this->newName);
        $this->validate([
            'newName' => ['required', 'string', 'max:120'],
            'template' => ['required', Rule::in(array_column(WorkflowTemplates::all(), 'key'))],
        ], [
            'template.in' => 'Escolha um dos modelos da lista.',
            'template.required' => 'Escolha um dos modelos da lista.',
            'newName.required' => 'Dê um nome à automação.',
            'newName.max' => 'O nome pode ter até 120 caracteres.',
        ]);

        $missing = WorkflowTemplates::resolve($this->template)['missing'];
        $publisher->create($this->newName, $this->user(), $this->template);
        $this->reset('showNew', 'newName', 'template');
        $this->notice = $missing === [] ? null : 'Criado. Estes setores do modelo não existem aqui: '.implode(', ', $missing).'. Escolha o setor nos blocos Transferir.';
    }

    public function duplicate(int $id, WorkflowPublisher $publisher): void
    {
        $this->authorize('supervisor');

        $publisher->duplicate(Workflow::query()->findOrFail($id), $this->user());
    }

    public function delete(int $id, WorkflowPublisher $publisher): void
    {
        $this->authorize('supervisor');

        $this->attempt(fn () => $publisher->delete(Workflow::query()->findOrFail($id)));
    }

    public function activate(int $workflowId, int $channelId, WorkflowPublisher $publisher): void
    {
        $this->authorize('supervisor');

        $this->attempt(fn () => $publisher->activate(Workflow::query()->findOrFail($workflowId), Channel::query()->findOrFail($channelId)));
    }

    public function deactivate(int $channelId, WorkflowPublisher $publisher): void
    {
        $this->authorize('supervisor');

        $publisher->deactivate(Channel::query()->findOrFail($channelId));
    }

    public function toggle(int $id): void
    {
        $this->expanded = $this->expanded === $id ? null : $id;
    }

    public function restore(int $workflowId, int $versionId, WorkflowPublisher $publisher): void
    {
        $this->authorize('supervisor');

        $workflow = Workflow::query()->findOrFail($workflowId);
        $publisher->restore($workflow, WorkflowVersion::query()->where('workflow_id', $workflow->id)->findOrFail($versionId), $this->user());
    }

    private function attempt(Closure $action): void
    {
        try {
            $action();
        } catch (DomainException $e) {
            Flux::toast(text: $e->getMessage(), variant: 'warning', duration: self::WARNING_TOAST_MS);
        }
    }

    private function user(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }

    public function render(): View
    {
        $workflows = Workflow::query()->withCount('versions')->with(['versions' => fn ($q) => $q->select(['id', 'workflow_id', 'number', 'published_by', 'published_at'])->with('publisher')->orderByDesc('number')])->orderBy('name')->get();

        $channels = Channel::query()->orderBy('name')->get();

        return view('livewire.automation.index', [
            'workflows' => $workflows,
            ...WorkflowCards::for($workflows, $channels),
            'channels' => $channels,
            'templates' => WorkflowTemplates::all(),
        ]);
    }
}
