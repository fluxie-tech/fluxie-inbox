<?php

namespace App\Livewire\Team;

use App\Enums\TicketStatus;
use App\Models\User;
use App\Support\PhoneFormat;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use stdClass;

/** Quem da equipe está online e em qual conversa (presença pelo navegador); a contagem de atendimentos vem do banco. */
#[Title('Equipe')]
class Index extends Component
{
    public function mount(): void
    {
        $this->authorize('supervisor');
    }

    /** Recalcula as contagens e as conversas abertas; o `ticket.updated` chega pelo navegador (`teamBoard`, com freio), não por aqui. */
    #[On('realtime-reconnected')]
    public function refresh(): void {}

    public function render(): View
    {
        return view('livewire.team.index', [
            'members' => User::query()->where('active', true)->orderBy('name')
                ->withCount(['assignedTickets as serving_count' => fn (Builder $query) => $query->where('status', TicketStatus::EM_ATENDIMENTO->value)])
                ->get(),
            // Pendente (automação) e encerrada ninguém atende: ficam fora da lista de conversas.
            // Sem hidratar modelos (com 2 mil abertos: 205 ms → 13 ms); o rótulo é o de Contact::label().
            'openTickets' => DB::table('tickets')->leftJoin('contacts', 'contacts.id', '=', 'tickets.contact_id')
                ->whereIn('tickets.status', [TicketStatus::AGUARDANDO->value, TicketStatus::EM_ATENDIMENTO->value])
                ->orderBy('tickets.id')->get(['tickets.id', 'tickets.protocol', 'tickets.contact_id', 'contacts.name', 'contacts.wa_id'])
                ->mapWithKeys(function (stdClass $row): array {
                    $name = is_string($row->name) ? trim($row->name) : '';
                    $label = $name !== '' ? $name : PhoneFormat::display(is_string($row->wa_id) ? $row->wa_id : null);

                    return [(int) filter_var($row->id, FILTER_VALIDATE_INT) => ['protocol' => $row->protocol, 'contact' => $row->contact_id === null ? null : $label]];
                }),
        ]);
    }
}
