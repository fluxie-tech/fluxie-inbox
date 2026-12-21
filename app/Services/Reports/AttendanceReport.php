<?php

namespace App\Services\Reports;

use App\Enums\ClosedReason;
use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Models\BusinessHour;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Services\Inbox\BusinessHours;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonInterval;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

use function array_any;
use function array_column;
use function array_filter;
use function array_keys;
use function array_map;
use function array_sum;
use function array_values;
use function arsort;
use function assert;
use function count;
use function intdiv;
use function is_int;
use function is_string;
use function max;
use function range;
use function round;
use function sort;
use function sprintf;

/**
 * Números de atendimento e SLA de primeira resposta sobre os tickets abertos no período (a espera da 1ª resposta conta só o
 * expediente), e a lista de quem espera resposta agora (perto de estourar ou estourado).
 *
 * @phpstan-type Agent array{id: int, name: string, assigned: int, closed: int, median_seconds: int|null, sla_percent: float|null}
 * @phpstan-type Response array{opened_at: CarbonImmutable, agent_id: int|null, seconds: int}
 * @phpstan-type Waiting array{id: int, contact: string, sector: string|null, agent: string|null, since: CarbonImmutable, due: CarbonImmutable, state: string}
 */
class AttendanceReport
{
    /** A lista de espera mostra os mais atrasados primeiro e para em 50. */
    private const WAITING_LIMIT = 50;

    /** Linhas do mapa de calor: segunda a domingo, pelo número do dia da semana (0 = domingo); colunas de 7h a 20h e "fora". */
    private const HEATMAP_DAYS = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 0 => 'dom'];

    private const HEATMAP_FIRST_HOUR = 7;

    private const HEATMAP_LAST_HOUR = 20;

    /** Com menos respostas medidas na janela a mediana não diz nada. */
    private const MIN_SAMPLES = 3;

    public function __construct(private readonly BusinessHours $hours) {}

    /**
     * `overdue` e `waiting` não dependem do período: são os tickets de agora que esperam resposta e já passaram do vencimento do SLA
     * (contado só no expediente) ou estão perto dele. `waiting_now`, `oldest_waiting` e `answered_now` também são de agora: os abertos com a
     * equipe (sem a Automação) que esperam resposta e os já respondidos, que aguardam o cliente. `closed_replies` são as respostas do período
     * dadas com a empresa fechada, que ficam fora da mediana e do SLA.
     *
     * @return array{opened: int, median_seconds: int|null, sla_percent: float|null, responses: list<Response>, closed_replies: int, waiting_now: int, oldest_waiting: CarbonImmutable|null, answered_now: int, overdue: int, waiting: list<Waiting>, waiting_more: int, by_sector: list<array{name: string, count: int}>, by_agent: list<Agent>, by_reason: list<array{name: string, count: int}>, by_tag: list<array{name: string, count: int}>, by_channel: list<array{name: string, count: int}>}
     */
    public function for(CarbonInterface $from, CarbonInterface $to, int $slaMinutes): array
    {
        $measured = $this->responses($from, $to, false);
        $responses = $this->inBusinessHours($measured);
        $seconds = array_column($responses, 'seconds');
        $now = now();
        $overdue = Ticket::query()->slaOverdue($now)->count();
        $open = (array) Ticket::query()->open()->whereIn('status', [TicketStatus::AGUARDANDO->value, TicketStatus::EM_ATENDIMENTO->value])
            ->selectRaw('count(waiting_since) as waiting, count(*) - count(waiting_since) as answered, min(waiting_since) as oldest')
            ->toBase()->first();

        return [
            'opened' => $this->period($from, $to, false)->count(),
            'median_seconds' => $this->median($seconds),
            'sla_percent' => $this->slaPercent($seconds, $slaMinutes),
            'responses' => $responses,
            'closed_replies' => count($measured) - count($responses),
            'waiting_now' => $this->int($open['waiting']),
            'oldest_waiting' => is_string($open['oldest']) ? CarbonImmutable::parse($open['oldest']) : null,
            'answered_now' => $this->int($open['answered']),
            'overdue' => $overdue,
            ...$this->waiting($now, $overdue),
            'by_sector' => $this->bySector($this->period($from, $to, false)),
            'by_agent' => $this->byAgent($this->period($from, $to, false), $responses, $slaMinutes),
            'by_reason' => $this->byReason($this->period($from, $to, false)),
            'by_tag' => $this->countBy($this->period($from, $to, false)->join('ticket_tag', 'ticket_tag.ticket_id', '=', 'tickets.id')->join('tags', 'tags.id', '=', 'ticket_tag.tag_id'), 'tags.name'),
            'by_channel' => $this->countBy($this->period($from, $to, false)->join('channels', 'channels.id', '=', 'tickets.channel_id'), 'channels.name'),
        ];
    }

    /**
     * Só os três números dos cartões, no intervalo [from, to) (o período anterior não repete o instante `from` do atual), para comparar com outro período sem refazer a parte "agora" do `for()`.
     *
     * @return array{opened: int, median_seconds: int|null, sla_percent: float|null}
     */
    public function summary(CarbonInterface $from, CarbonInterface $to, int $slaMinutes): array
    {
        $seconds = array_column($this->inBusinessHours($this->responses($from, $to, true)), 'seconds');

        return [
            'opened' => $this->period($from, $to, true)->count(),
            'median_seconds' => $this->median($seconds),
            'sla_percent' => $this->slaPercent($seconds, $slaMinutes),
        ];
    }

    /**
     * Uma linha por ticket aberto no período (fora o importado) cuja 1ª resposta humana atendeu uma espera medida: `seconds` é o
     * tempo de expediente entre o início dessa espera e a resposta.
     *
     * @return list<Response>
     */
    private function responses(CarbonInterface $from, CarbonInterface $to, bool $endExclusive): array
    {
        $hours = $this->hours->snapshot();
        $zone = config()->string('app.timezone');

        return [...$this->period($from, $to, $endExclusive)->whereNotNull('tickets.first_human_reply_at')->whereNotNull('tickets.first_wait_started_at')
            ->get(['tickets.opened_at', 'tickets.assigned_user_id', 'tickets.first_wait_started_at', 'tickets.first_human_reply_at'])
            ->map(fn (object $row): array => [
                'opened_at' => CarbonImmutable::parse($this->text($row->opened_at), $zone),
                'agent_id' => $row->assigned_user_id === null ? null : $this->int($row->assigned_user_id),
                'seconds' => $hours->businessSecondsBetween(CarbonImmutable::parse($this->text($row->first_wait_started_at), $zone), CarbonImmutable::parse($this->text($row->first_human_reply_at), $zone)),
            ])];
    }

    /**
     * Só as respostas que gastaram expediente: a de 0 s foi dada com a empresa fechada a quem esperava desde o fechamento (feriado, balanço,
     * fim de semana) e daria SLA de 100 % sem ninguém atender no horário; fica fora como em {@see self::medianFirstResponse()}.
     *
     * @param  list<Response>  $responses
     * @return list<Response>
     */
    private function inBusinessHours(array $responses): array
    {
        return array_values(array_filter($responses, fn (array $response): bool => $response['seconds'] !== 0));
    }

    /**
     * Mediana, em segundos de expediente, da espera até a primeira resposta humana dada na janela (`$window` até agora), para a
     * estimativa que o cliente lê. `$sector` nulo soma todos os setores e a Fila geral. Descarta amostra de 0 s (resposta dada
     * com a empresa fechada a quem esperava desde antes: puxaria a mediana para zero logo depois de abrir) e devolve `null`
     * com menos de `MIN_SAMPLES` amostras. Sem cache: quem chama decide.
     */
    public function medianFirstResponse(?Sector $sector, CarbonInterval $window): ?int
    {
        $hours = $this->hours->snapshot();
        $zone = config()->string('app.timezone');

        $seconds = [...$this->withoutImported(DB::table('tickets'))
            ->whereBetween('tickets.first_human_reply_at', [now()->sub($window), now()])
            ->whereNotNull('tickets.first_wait_started_at')
            ->when($sector, fn (Builder $q, Sector $s) => $q->where('tickets.sector_id', $s->id))
            ->get(['tickets.first_wait_started_at', 'tickets.first_human_reply_at'])
            ->map(fn (object $row): int => $hours->businessSecondsBetween(CarbonImmutable::parse($this->text($row->first_wait_started_at), $zone), CarbonImmutable::parse($this->text($row->first_human_reply_at), $zone)))
            ->filter(fn (int $s): bool => $s > 0)];

        return count($seconds) < self::MIN_SAMPLES ? null : $this->median($seconds);
    }

    /**
     * % de respostas dentro do SLA por dia (dia de `opened_at` no fuso de exibição), de `from` a `to` inclusive; dia sem resposta medida tem `percent` nulo.
     *
     * @param  list<Response>  $responses
     * @return list<array{day: string, label: string, percent: float|null}>
     */
    public function dailySla(array $responses, int $slaMinutes, CarbonInterface $from, CarbonInterface $to): array
    {
        $zone = config()->string('app.display_timezone');
        $byDay = [];

        foreach ($responses as $response) {
            $byDay[$response['opened_at']->setTimezone($zone)->format('Y-m-d')][] = $response['seconds'] <= $slaMinutes * 60;
        }

        $points = [];

        for ($day = CarbonImmutable::instance($from)->setTimezone($zone)->startOfDay(); $day->lte($to); $day = $day->addDay()) {
            $met = $byDay[$day->format('Y-m-d')] ?? [];
            $points[] = ['day' => $day->format('Y-m-d'), 'label' => $day->format('d/m'), 'percent' => $met === [] ? null : count(array_filter($met)) / count($met) * 100];
        }

        return $points;
    }

    /**
     * Mensagens recebidas (`in`) no período, de tickets não importados, por dia da semana (seg a dom) e hora no fuso de exibição: colunas 7h a 20h
     * e "fora" (o resto do dia). `business`: a hora inteira cabe numa faixa cadastrada daquele dia (hora que só encosta na faixa não conta).
     *
     * @return array{rows: list<array{day: string, cells: list<array{hour: string, count: int, business: bool}>}>, max: int}
     */
    public function heatmap(CarbonInterface $from, CarbonInterface $to): array
    {
        // `sent_at` é timestamp sem fuso, gravado em `app.timezone`: duas conversões levam ao relógio do fuso de exibição.
        $local = '(messages.sent_at at time zone ? at time zone ?)';
        $stored = config()->string('app.timezone');
        $display = config()->string('app.display_timezone');

        $counts = [];

        foreach ($this->withoutImported(DB::table('messages')->join('tickets', 'tickets.id', '=', 'messages.ticket_id')
            ->whereBetween('messages.sent_at', [$from, $to])->where('messages.direction', MessageDirection::IN->value))
            ->selectRaw("extract(dow from $local)::int as dow, extract(hour from $local)::int as hour, count(*) as total", [$stored, $display, $stored, $display])
            ->groupBy('dow', 'hour')->get() as $row) {
            $counts[$this->int($row->dow)][$this->int($row->hour)] = $this->int($row->total);
        }

        // Faixas de cada dia: [abre, fecha] como 'HH:MM:SS' (o formato do banco).
        $windows = BusinessHour::query()->get()->groupBy('weekday')
            ->map(fn ($day): array => $day->map(fn (BusinessHour $w): array => [$w->opens_at, $w->closes_at])->all())->all();
        $totals = [];
        $rows = [];

        foreach (self::HEATMAP_DAYS as $weekday => $day) {
            $cells = [];

            foreach ([...range(self::HEATMAP_FIRST_HOUR, self::HEATMAP_LAST_HOUR), null] as $hour) {
                $count = $hour === null
                    ? array_sum(array_filter($counts[$weekday] ?? [], fn (int $h): bool => $h < self::HEATMAP_FIRST_HOUR || $h > self::HEATMAP_LAST_HOUR, ARRAY_FILTER_USE_KEY))
                    : $counts[$weekday][$hour] ?? 0;
                $totals[] = $count;
                $cells[] = [
                    'hour' => $hour === null ? 'fora' : $hour.'h',
                    'count' => $count,
                    'business' => $hour !== null && array_any($windows[$weekday] ?? [], fn (array $w): bool => $w[0] <= sprintf('%02d:00:00', $hour) && $w[1] >= sprintf('%02d:00:00', $hour + 1)),
                ];
            }

            $rows[] = ['day' => $day, 'cells' => $cells];
        }

        return ['rows' => $rows, 'max' => max($totals)];
    }

    /** Histórico importado não é atendimento deste sistema: fora dos números. */
    private function period(CarbonInterface $from, CarbonInterface $to, bool $endExclusive): Builder
    {
        return $this->withoutImported(DB::table('tickets')
            ->when($endExclusive, fn (Builder $q) => $q->where('tickets.opened_at', '>=', $from)->where('tickets.opened_at', '<', $to), fn (Builder $q) => $q->whereBetween('tickets.opened_at', [$from, $to])));
    }

    private function withoutImported(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('tickets.closed_reason')->orWhere('tickets.closed_reason', '<>', ClosedReason::IMPORTADO->value));
    }

    /** @param  list<int>  $seconds */
    private function slaPercent(array $seconds, int $slaMinutes): ?float
    {
        return $seconds === [] ? null : round(count(array_filter($seconds, fn (int $s): bool => $s <= $slaMinutes * 60)) / count($seconds) * 100, 1);
    }

    /**
     * Com número par de linhas, a média dos dois do meio.
     *
     * @param  list<int>  $values
     */
    private function median(array $values): ?int
    {
        if ($values === []) {
            return null;
        }

        sort($values);
        // Os dois do meio (o mesmo valor, se a contagem é ímpar); a média arredonda a metade para cima.
        $low = $values[intdiv(count($values) - 1, 2)];
        $high = $values[intdiv(count($values), 2)];

        return intdiv($low + $high + 1, 2);
    }

    /**
     * Vencidos primeiro (do mais antigo), depois os perto de estourar, até 50 linhas; `waiting_more` é quanto passou disso.
     *
     * @return array{waiting: list<Waiting>, waiting_more: int}
     */
    private function waiting(CarbonInterface $now, int $overdueCount): array
    {
        $near = Ticket::query()->slaNear($now);
        $total = $overdueCount + $near->count();

        $tickets = Ticket::query()->slaOverdue($now)->with(['contact', 'sector', 'assignee'])->orderBy('sla_due_at')->orderBy('id')->limit(self::WAITING_LIMIT)->get();

        $tickets = $tickets->concat($near->with(['contact', 'sector', 'assignee'])->orderBy('sla_due_at')->orderBy('id')->limit(self::WAITING_LIMIT - $tickets->count())->get());

        // As duas colunas vêm preenchidas pelos escopos; o ticket sem uma delas fica de fora em vez de virar erro de chave.
        $since = $tickets->mapWithKeys(fn (Ticket $ticket): array => [$ticket->id => $ticket->waiting_since])->filter();
        $due = $tickets->mapWithKeys(fn (Ticket $ticket): array => [$ticket->id => $ticket->sla_due_at])->filter();
        $rows = [];

        foreach ($tickets->only($since->keys()->intersect($due->keys())->all()) as $ticket) {
            assert($ticket->contact instanceof Contact);

            $rows[] = [
                'id' => $ticket->id,
                'contact' => $ticket->contact->label(),
                'sector' => $ticket->sector?->name,
                'agent' => $ticket->assignee?->name,
                'since' => $since[$ticket->id],
                'due' => $due[$ticket->id],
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
        return [...$period->leftJoin('sectors', 'sectors.id', '=', 'tickets.sector_id')
            ->groupBy('sectors.name')
            ->selectRaw("coalesce(sectors.name, 'Fila geral') as name, count(*) as count")
            ->orderByDesc('count')->orderBy('name')
            ->get()
            ->map(fn (object $row): array => ['name' => $this->text($row->name), 'count' => $this->int($row->count)])];
    }

    /**
     * Os encerrados do período por motivo: o motivo escolhido por quem encerrou ou, sem ele, quem encerrou (atendente, Automação, inatividade, mescla),
     * para separar o que a equipe fechou do que fechou sozinho.
     *
     * @return list<array{name: string, count: int}>
     */
    private function byReason(Builder $period): array
    {
        $counts = [];

        foreach ($period->where('tickets.status', TicketStatus::ENCERRADO->value)
            ->leftJoin('close_reasons', 'close_reasons.id', '=', 'tickets.close_reason_id')
            ->groupBy('close_reasons.name', 'tickets.closed_reason')
            ->selectRaw('close_reasons.name as name, tickets.closed_reason as kind, count(*) as count')
            ->get() as $row) {
            $name = is_string($row->name) ? $row->name : (is_string($row->kind) ? ClosedReason::from($row->kind)->label() : 'Sem motivo');
            $counts[$name] = ($counts[$name] ?? 0) + $this->int($row->count);
        }

        arsort($counts);

        return array_map(fn (string $name, int $count): array => ['name' => $name, 'count' => $count], array_keys($counts), $counts);
    }

    /**
     * Tickets do período por um nome (etiqueta da conversa, canal), do maior para o menor.
     *
     * @param  'tags.name'|'channels.name'  $column  coluna fixa do código, nunca entrada de fora (vai para o SQL)
     * @return list<array{name: string, count: int}>
     */
    private function countBy(Builder $query, string $column): array
    {
        return [...$query->groupBy($column)
            ->selectRaw($column.' as name, count(*) as count')
            ->orderByDesc('count')->orderBy('name')
            ->get()
            ->map(fn (object $row): array => ['name' => $this->text($row->name), 'count' => $this->int($row->count)])];
    }

    /**
     * Mediana e % dentro do SLA por pessoa saem das mesmas `$responses` do cartão geral (mesmo cálculo, expediente incluso).
     *
     * @param  list<Response>  $responses
     * @return list<Agent>
     */
    private function byAgent(Builder $period, array $responses, int $slaMinutes): array
    {
        $secondsByAgent = [];

        foreach ($responses as $response) {
            $secondsByAgent[$response['agent_id']][] = $response['seconds'];
        }

        return [...$period->join('users', 'users.id', '=', 'tickets.assigned_user_id')
            ->groupBy('users.id', 'users.name')
            ->selectRaw("users.id as id, users.name as name, count(*) as assigned, count(*) filter (where tickets.status = 'encerrado') as closed")
            ->orderByDesc('assigned')->orderBy('users.name')
            ->get()
            ->map(fn (object $row): array => [
                'id' => $this->int($row->id),
                'name' => $this->text($row->name),
                'assigned' => $this->int($row->assigned),
                'closed' => $this->int($row->closed),
                'median_seconds' => $this->median($secondsByAgent[$this->int($row->id)] ?? []),
                'sla_percent' => $this->slaPercent($secondsByAgent[$this->int($row->id)] ?? [], $slaMinutes),
            ])];
    }

    private function text(mixed $value): string
    {
        assert(is_string($value));

        return $value;
    }

    private function int(mixed $value): int
    {
        assert(is_int($value));

        return $value;
    }
}
