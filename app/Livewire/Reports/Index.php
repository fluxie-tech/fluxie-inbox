<?php

namespace App\Livewire\Reports;

use App\Console\Commands\CheckSlaCommand;
use App\Services\Reports\AttendanceReport;
use App\Settings\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Relatórios')]
class Index extends Component
{
    public const PERIODS = ['hoje' => 'Hoje', '7' => '7 dias', '30' => '30 dias'];

    #[Url]
    public string $period = '7';

    public function mount(): void
    {
        $this->authorize('supervisor');
    }

    public function render(AttendanceReport $report): View
    {
        $period = array_key_exists($this->period, self::PERIODS) ? $this->period : '7';
        // "Hoje" é o dia de Brasília; o banco guarda em `app.timezone` e o construtor de consultas não converte o fuso.
        $now = CarbonImmutable::now(config()->string('app.display_timezone'));
        $from = $period === 'hoje' ? $now->startOfDay() : $now->subDays((int) $period)->startOfDay();

        $zone = config()->string('app.timezone');
        $sla = CompanySettings::slaMinutes();
        $data = $report->for($from->setTimezone($zone), $now->setTimezone($zone), $sla);
        // Hoje compara com ontem até a mesma hora; 7 e 30 dias, com o trecho de mesmo tamanho logo antes (meio-aberto: o instante `from` fica só no atual).
        [$previousFrom, $previousTo] = $period === 'hoje'
            ? [$from->subDay(), $now->subDay()]
            : [$from->subSeconds($now->getTimestamp() - $from->getTimestamp()), $from];
        $previous = $report->summary($previousFrom->setTimezone($zone), $previousTo->setTimezone($zone), $sla);

        return view('livewire.reports.index', [
            'data' => $data,
            'trend' => $period === 'hoje' ? null : $report->dailySla($data['responses'], $sla, $from, $now),
            'heatmap' => $report->heatmap($from->setTimezone($zone), $now->setTimezone($zone)),
            'notes' => $this->notes($data, $previous, $period === 'hoje' ? 'ontem até agora' : self::PERIODS[$period].' anteriores'),
            'sla' => $sla,
            'target' => CompanySettings::slaTargetPercent(),
            'schedulerStale' => $this->schedulerStale(),
            'from' => $from,
        ]);
    }

    /**
     * Abertos e mediana em % relativa, SLA em pontos; sem base (anterior nulo ou zero) fica sem nota.
     *
     * @param  array{opened: int, median_seconds: int|null, sla_percent: float|null}  $data
     * @param  array{opened: int, median_seconds: int|null, sla_percent: float|null}  $previous
     * @return array{opened: string|null, median: string|null, sla: string|null}
     */
    private function notes(array $data, array $previous, string $label): array
    {
        $relative = fn (?int $current, ?int $before): ?string => $current === null || ! $before ? null : self::change((int) round(($current - $before) / $before * 100), '%', $label);
        $points = $data['sla_percent'] === null || $previous['sla_percent'] === null ? null : (int) round($data['sla_percent'] - $previous['sla_percent']);

        return [
            'opened' => $previous['opened'] > 0 ? $relative($data['opened'], $previous['opened']) : null,
            'median' => $relative($data['median_seconds'], $previous['median_seconds']),
            'sla' => $points === null ? null : self::change($points, abs($points) === 1 ? ' ponto' : ' pontos', $label),
        ];
    }

    /** "+12% vs 7 dias anteriores", "−5% ..." (sinal de menos de verdade) ou, sem diferença, "sem mudança vs ...". */
    private static function change(int $delta, string $unit, string $label): string
    {
        $text = $delta > 0 ? "+{$delta}" : '−'.abs($delta);

        return ($delta === 0 ? 'sem mudança' : $text.$unit).' vs '.$label;
    }

    /** A rotina de SLA grava a batida a cada minuto; sem batida nos últimos 3 minutos (ou nunca), os alertas podem estar parados. */
    private function schedulerStale(): bool
    {
        $beat = Cache::get(CheckSlaCommand::HEARTBEAT);

        // O Redis guarda número sem serializar e o devolve como texto: aceita `"1793…"` além de `1793…`.
        return ! is_numeric($beat) || now()->getTimestamp() - (int) $beat > 180;
    }

    /** "3 min 12 s", ou um traço quando não há dado. */
    public static function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        return intdiv($seconds, 60).' min '.($seconds % 60).' s';
    }
}
