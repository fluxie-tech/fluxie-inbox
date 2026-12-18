<?php

namespace App\Livewire\Team;

use App\Enums\TicketStatus;
use App\Models\User;
use App\Services\Reports\AttendanceReport;
use App\Services\Team\UserActivity;
use App\Settings\CompanySettings;
use App\Support\PhoneFormat;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;
use stdClass;

use function filter_var;
use function is_string;
use function trim;

/** Quem da equipe está online e em qual conversa (presença pelo navegador); carga, primeira resposta e SLA de hoje vêm do banco. */
#[Title('Equipe')]
class Index extends Component
{
    /**
     * Recalcula as contagens e as conversas abertas; o `ticket.updated` chega pelo navegador (`teamBoard`, com freio), não por aqui.
     *
     * @var array<string, string>
     */
    protected $listeners = ['realtime-reconnected' => '$refresh'];

    public function mount(): void
    {
        $this->authorize('supervisor');
    }

    public function render(AttendanceReport $report): View
    {
        $members = User::query()->where('active', true)->orderBy('name')->with('sectors:id,name')
            ->withCount(['assignedTickets as serving_count' => fn (Builder $query) => $query->where('status', TicketStatus::EM_ATENDIMENTO->value)])
            ->get();
        // Sem uso há 10 min (o canal `team` diz quem está online; o navegador junta os dois). Uma leitura do cache para todos.
        $uses = (new UserActivity)->lastUseMany($members);
        // "Hoje" é o dia de Brasília (como Relatórios › Hoje); a mediana e o SLA por pessoa saem da mesma conta do relatório, sem consulta por pessoa.
        $now = CarbonImmutable::now(config()->string('app.display_timezone'));
        $zone = config()->string('app.timezone');
        // Cache de 60 s por dia e prazo, dividido entre todas as abas de supervisor: o relatório inteiro roda no máximo uma vez por minuto.
        $slaMinutes = CompanySettings::slaMinutes();
        $today = Cache::remember(
            'team-today:'.$now->format('Y-m-d').':'.$slaMinutes,
            60,
            function () use ($report, $now, $zone, $slaMinutes): array {
                $day = $report->for($now->startOfDay()->setTimezone($zone), $now->setTimezone($zone), $slaMinutes);

                return ['sla_percent' => $day['sla_percent'], 'by_agent' => $day['by_agent']];
            },
        );

        $open = DB::table('tickets')->leftJoin('contacts', 'contacts.id', '=', 'tickets.contact_id')
            ->whereIn('tickets.status', [TicketStatus::AGUARDANDO->value, TicketStatus::EM_ATENDIMENTO->value])
            ->orderBy('tickets.id')->get(['tickets.id', 'tickets.protocol', 'tickets.status', 'tickets.assigned_user_id', 'tickets.contact_id', 'contacts.name', 'contacts.wa_id']);

        return view('livewire.team.index', [
            'members' => $members,
            'awayIds' => $members->filter(fn (User $member): bool => UserActivity::isAway($uses[$member->id]))->pluck('id')->values()->all(),
            'ids' => $members->pluck('id')->values()->all(),
            'servingTotal' => $open->where('status', TicketStatus::EM_ATENDIMENTO->value)->whereIn('assigned_user_id', $members->modelKeys())->count(),
            'queueCount' => $open->where('status', TicketStatus::AGUARDANDO->value)->whereNull('assigned_user_id')->count(),
            'slaToday' => $today['sla_percent'],
            'target' => CompanySettings::slaTargetPercent(),
            'today' => collect($today['by_agent'])->keyBy('id')->all(),
            // Pendente (automação) e encerrada ninguém atende: ficam fora da lista de conversas.
            // Sem hidratar modelos (com 2 mil abertos: 205 ms → 13 ms); o rótulo é o de Contact::label().
            'openTickets' => $open->mapWithKeys(function (stdClass $row): array {
                $name = is_string($row->name) ? trim($row->name) : '';
                $label = $name !== '' ? $name : PhoneFormat::display(is_string($row->wa_id) ? $row->wa_id : null);

                return [(int) filter_var($row->id, FILTER_VALIDATE_INT) => ['protocol' => $row->protocol, 'contact' => $row->contact_id === null ? null : $label]];
            }),
        ]);
    }
}
