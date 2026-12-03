<?php

namespace App\Livewire\Team;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Quem da equipe está online e em qual conversa (presença pelo navegador); a contagem de atendimentos vem do banco. */
#[Title('Equipe')]
class Index extends Component
{
    public function mount(): void
    {
        $this->authorize('supervisor');
    }

    /** Recalcula as contagens e as conversas assinadas; as que saem da lista largam o canal quando o elemento some. */
    #[On('echo-private:inbox,.ticket.updated')]
    #[On('realtime-reconnected')]
    public function refresh(): void {}

    public function render(): View
    {
        return view('livewire.team.index', [
            'members' => User::query()->where('active', true)->orderBy('name')
                ->withCount(['assignedTickets as serving_count' => fn (Builder $query) => $query->where('status', TicketStatus::EM_ATENDIMENTO->value)])
                ->get(),
            // Pendente (automação) e encerrada ninguém atende: não assinam o canal.
            'tickets' => Ticket::query()->with('contact')
                ->whereIn('status', [TicketStatus::AGUARDANDO->value, TicketStatus::EM_ATENDIMENTO->value])
                ->orderBy('id')->get(),
        ]);
    }
}
