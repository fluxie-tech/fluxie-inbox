<?php

namespace App\Livewire\Automation;

use App\Models\Channel;
use App\Models\Sector;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Bot\WorkflowPublisher;
use App\Services\Bot\WorkflowTemplates;
use DomainException;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Automação')]
class Index extends Component
{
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

    private function attempt(\Closure $action): void
    {
        try {
            $action();
        } catch (DomainException $e) {
            Flux::toast(text: $e->getMessage(), variant: 'warning', duration: 8000);
        }
    }

    private function user(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }

    /**
     * Resumo do rascunho para o cartão: quantos blocos e quantos setores ele cita (os fixos dos blocos Transferir; com
     * Menu de setores, a união deles com os setores que o menu mostra).
     *
     * @param  array<string, mixed>  $draft
     * @param  Collection<array-key, mixed>  $menuIds  ids dos setores visíveis no menu, consultados uma vez por render
     * @param  Collection<array-key, mixed>  $existingIds  ids dos setores não apagados (qualquer status), consultados uma vez por render
     * @return array{nodes: int, sectors: int}
     */
    private function summary(array $draft, Collection $menuIds, Collection $existingIds): array
    {
        $raw = $draft['nodes'] ?? [];
        $nodes = collect(is_array($raw) ? $raw : []);
        // O JSON do rascunho traz o id como int ou texto de inteiro ("1e3" e "5.7" não valem); setor apagado não conta.
        $rawIds = $nodes->where('type', 'transferir')->pluck('data.setor_id');
        $validIds = $rawIds->map(fn ($id): int|false => filter_var($id, FILTER_VALIDATE_INT))->filter(fn ($id): bool => $id !== false);
        $fixed = $validIds->filter(fn (int $id): bool => $existingIds->contains($id));
        $ids = $nodes->contains('type', 'menu_setores') ? $fixed->merge($menuIds) : $fixed;

        return ['nodes' => $nodes->count(), 'sectors' => $ids->unique()->count()];
    }

    public function render(): View
    {
        $workflows = Workflow::query()->withCount('versions')->with(['versions' => fn ($q) => $q->select(['id', 'workflow_id', 'number', 'published_by', 'published_at'])->with('publisher')->orderByDesc('number')])->orderBy('name')->get();

        $menuIds = Sector::query()->visibleInMenu()->pluck('id');
        $existingIds = Sector::query()->pluck('id');

        // Estado e gatilho vêm das versões e dos canais já lidos: nenhuma consulta por cartão.
        $channels = Channel::query()->orderBy('name')->get();
        $linked = $channels->whereNotNull('workflow_id')->groupBy('workflow_id');

        return view('livewire.automation.index', [
            'workflows' => $workflows,
            'states' => $workflows->mapWithKeys(fn (Workflow $workflow): array => [$workflow->id => match (true) {
                $workflow->versions_count === 0 => 'Rascunho',
                $linked->has($workflow->id) => 'Ativo',
                default => 'Publicado',
            }]),
            'triggers' => $workflows->mapWithKeys(function (Workflow $workflow) use ($linked): array {
                $on = $linked->get($workflow->id);

                return [$workflow->id => $on === null
                    ? 'Sem canal: não atende nenhuma conversa nova'
                    : 'Toda conversa nova no WhatsApp '.Arr::join($on->pluck('name')->all(), ', ', ' e ')];
            }),
            'summaries' => $workflows->mapWithKeys(fn (Workflow $workflow): array => [$workflow->id => $this->summary($workflow->draft, $menuIds, $existingIds)]),
            'channels' => $channels,
            'templates' => WorkflowTemplates::all(),
        ]);
    }
}
