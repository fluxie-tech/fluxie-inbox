<?php

namespace App\Livewire\Audit;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** A auditoria do sistema (acesso, usuários, backup e restauração, configurações), só para o admin. A de tickets é `Audit\Index`. */
#[Title('Auditoria do sistema')]
class SystemLog extends Component
{
    use WithPagination;

    /** Os registros ficam 365 dias (`app:purge-audit-logs`): aqui o período chega até lá. */
    public const PERIODS = Index::PERIODS + ['90' => '90 dias', '365' => '1 ano'];

    private const DAYS = Index::DAYS + ['90' => 90, '365' => 365];

    private const PER_PAGE = 25;

    #[Url]
    public string $period = '7';

    #[Url]
    public string $group = '';

    #[Url]
    public ?int $userId = null;

    public function mount(): void
    {
        $this->authorize('admin');
    }

    public function updatedPeriod(): void
    {
        $this->resetPage();
    }

    public function updatedGroup(): void
    {
        $this->resetPage();
    }

    public function updatedUserId(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $now = CarbonImmutable::now(config()->string('app.display_timezone'));
        $since = $now->subDays(self::DAYS[$this->period] ?? 7)->startOfDay();

        $actions = in_array($this->group, AuditAction::groups(), true)
            ? array_filter(AuditAction::cases(), fn (AuditAction $action): bool => $action->group() === $this->group)
            : null;

        return view('livewire.audit.system-log', [
            'logs' => AuditLog::query()
                ->where('created_at', '>=', $since->setTimezone(config()->string('app.timezone')))
                ->when($actions !== null, fn ($query) => $query->whereIn('action', $actions))
                ->when($this->userId !== null, fn ($query) => $query->where('actor_user_id', $this->userId))
                ->latest('created_at')->latest('id')
                ->paginate(self::PER_PAGE),
            'groups' => AuditAction::groups(),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
