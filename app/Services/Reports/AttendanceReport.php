<?php

namespace App\Services\Reports;

use App\Enums\ClosedReason;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Números de atendimento e SLA de primeira resposta, calculados no banco sobre os tickets abertos no período, e a lista de quem
 * espera resposta agora (perto de estourar ou estourado).
 *
 * @phpstan-type Agent array{name: string, assigned: int, closed: int, median_seconds: int|null}
 * @phpstan-type Waiting array{contact: string, sector: string|null, agent: string|null, since: CarbonImmutable, due: CarbonImmutable, state: string}
 */
class AttendanceReport
{
    /** A lista de espera mostra os mais atrasados primeiro e para em 50. */
    private const WAITING_LIMIT = 50;

    private const MEDIAN = 'percentile_cont(0.5) within group (order by extract(epoch from tickets.first_human_reply_at - tickets.opened_at))';

    /**
     * `overdue` e `waiting` não dependem do período: são os tickets de agora que esperam resposta e já passaram do vencimento do SLA
     * (contado só no expediente) ou estão perto dele.
     *
     * @return array{opened: int, median_seconds: int|null, sla_percent: float|null, overdue: int, waiting: list<Waiting>, waiting_more: int, by_sector: list<array{name: string, count: int}>, by_agent: list<Agent>}
     */
    public function for(CarbonInterface $from, CarbonInterface $to, int $slaMinutes): array
    {
        // Histórico importado não é atendimento deste sistema: fora dos números.
        $period = fn (): Builder => DB::table('tickets')->whereBetween('tickets.opened_at', [$from, $to])
            ->where(fn (Builder $q) => $q->whereNull('tickets.closed_reason')->orWhere('tickets.closed_reason', '<>', ClosedReason::IMPORTADO->value));
        $answered = fn (): Builder => $period()->whereNotNull('tickets.first_human_reply_at');

        $sla = $answered()->selectRaw('count(*) as total, count(*) filter (where tickets.first_human_reply_at - tickets.opened_at <= make_interval(secs => ?)) as within', [$slaMinutes * 60])->first();
        $total = $this->int($sla->total ?? 0);
        $now = now();
        $overdue = Ticket::query()->slaOverdue($now)->count();

        return [
            'opened' => $period()->count(),
            'median_seconds' => $this->nullableInt($answered()->selectRaw(self::MEDIAN.' as median')->value('median')),
            'sla_percent' => $total === 0 ? null : round($this->int($sla->within ?? 0) / $total * 100, 1),
            'overdue' => $overdue,
            ...$this->waiting($now, $overdue),
            'by_sector' => $this->bySector($period()),
            'by_agent' => $this->byAgent($period()),
        ];
    }

    /**
     * Vencidos primeiro (do mais antigo), depois os perto de estourar, até 50 linhas; `waiting_more` é quanto passou disso.
     *
     * @return array{waiting: list<Waiting>, waiting_more: int}
     */
    private function waiting(CarbonInterface $now, int $overdueCount): array
    {
        $near = Ticket::query()->slaNear($now);
        $total = $overdueCount + (clone $near)->count();

        $tickets = Ticket::query()->slaOverdue($now)->with(['contact', 'sector', 'assignee'])->orderBy('sla_due_at')->orderBy('id')->limit(self::WAITING_LIMIT)->get();

        if ($tickets->count() < self::WAITING_LIMIT) {
            $tickets = $tickets->concat($near->with(['contact', 'sector', 'assignee'])->orderBy('sla_due_at')->orderBy('id')->limit(self::WAITING_LIMIT - $tickets->count())->get());
        }

        $rows = [];

        foreach ($tickets as $ticket) {
            if ($ticket->waiting_since === null || $ticket->sla_due_at === null) {
                continue;
            }

            $rows[] = [
                'contact' => $ticket->contact?->label() ?? '—',
                'sector' => $ticket->sector?->name,
                'agent' => $ticket->assignee?->name,
                'since' => $ticket->waiting_since,
                'due' => $ticket->sla_due_at,
                'state' => $ticket->slaState($now) ?? 'perto',
            ];
        }

        return ['waiting' => $rows, 'waiting_more' => max(0, $total - self::WAITING_LIMIT)];
    }

    /**
     * @return list<array{name: string, count: int}>
     */
    private function bySector(Builder $period): array
    {
        return array_values($period->leftJoin('sectors', 'sectors.id', '=', 'tickets.sector_id')
            ->groupBy('sectors.name')
            ->selectRaw("coalesce(sectors.name, 'Fila geral') as name, count(*) as count")
            ->orderByDesc('count')->orderBy('name')
            ->get()
            ->map(fn (object $row): array => ['name' => $this->text($row->name), 'count' => $this->int($row->count)])
            ->all());
    }

    /**
     * @return list<Agent>
     */
    private function byAgent(Builder $period): array
    {
        return array_values($period->join('users', 'users.id', '=', 'tickets.assigned_user_id')
            ->groupBy('users.id', 'users.name')
            ->selectRaw("users.name as name, count(*) as assigned, count(*) filter (where tickets.status = 'encerrado') as closed, ".self::MEDIAN.' filter (where tickets.first_human_reply_at is not null) as median')
            ->orderByDesc('assigned')->orderBy('users.name')
            ->get()
            ->map(fn (object $row): array => [
                'name' => $this->text($row->name),
                'assigned' => $this->int($row->assigned),
                'closed' => $this->int($row->closed),
                'median_seconds' => $this->nullableInt($row->median),
            ])
            ->all());
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function int(mixed $value): int
    {
        return is_numeric($value) ? (int) round((float) $value) : 0;
    }

    private function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) round((float) $value) : null;
    }
}
