<?php

declare(strict_types=1);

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

use function abs;
use function array_key_exists;
use function intdiv;
use function is_numeric;
use function round;
use function str_starts_with;
use function substr;

#[Title('Relatórios')]
class Index extends Component
{
    public const PERIODS = ['hoje' => 'Hoje', '7' => '7 dias', '30' => '30 dias'];

    /** Quantos dias para trás cada período olha ("hoje" é só o dia de hoje). */
    private const DAYS = ['hoje' => 0, '7' => 7, '30' => 30];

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
        $from = $now->subDays(self::DAYS[$period])->startOfDay();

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
            'notes' => $this->notes($data, $previous, $period === 'hoje' ? 'ontem até agora' : 'os '.self::PERIODS[$period].' anteriores'),
            'sla' => $sla,
            'target' => CompanySettings::slaTargetPercent(),
            'schedulerStale' => $this->schedulerStale(),
            'from' => $from,
        ]);
    }

    /**
     * Atendimentos e mediana em % relativa, SLA em pontos; sem base (anterior nulo ou zero) fica sem nota. `direction` é a seta do cartão (igual, nenhuma);
     * `better` diz se a mudança é boa pelo sentido da métrica (mediana que desce e SLA que sobe melhoram; atendimentos não são bons nem ruins).
     *
     * @param  array{opened: int, median_seconds: int|null, sla_percent: float|null}  $data
     * @param  array{opened: int, median_seconds: int|null, sla_percent: float|null}  $previous
     * @return array{opened: array{text: string, direction: 'up'|'down'|null, better: bool|null}|null, median: array{text: string, direction: 'up'|'down'|null, better: bool|null}|null, sla: array{text: string, direction: 'up'|'down'|null, better: bool|null}|null}
     */
    private function notes(array $data, array $previous, string $label): array
    {
        $relative = fn (?int $current, ?int $before): ?array => $current === null || ! $before ? null : self::change((int) round(($current - $before) / $before * 100), ' %', $label);
        $points = $data['sla_percent'] === null || $previous['sla_percent'] === null ? null : (int) round($data['sla_percent'] - $previous['sla_percent']);

        return [
            'opened' => self::judge($relative($data['opened'], $previous['opened']), null),
            'median' => self::judge($relative($data['median_seconds'], $previous['median_seconds']), 'down'),
            'sla' => self::judge($points === null ? null : self::change($points, abs($points) === 1 ? ' ponto' : ' pontos', $label), 'up'),
        ];
    }

    /**
     * Junta à nota se a mudança é boa: `$good` é o sentido que melhora; nulo quando a métrica não tem sentido bom (mais atendimentos não é melhor nem pior).
     *
     * @param  array{text: string, direction: 'up'|'down'|null}|null  $note
     * @param  'up'|'down'|null  $good
     * @return array{text: string, direction: 'up'|'down'|null, better: bool|null}|null
     */
    private static function judge(?array $note, ?string $good): ?array
    {
        if ($note === null) {
            return null;
        }

        return $note + ['better' => $good === null || $note['direction'] === null ? null : $note['direction'] === $good];
    }

    /**
     * "+12 % sobre os 7 dias anteriores", "−5 % ..." (sinal de menos de verdade) ou, sem diferença, "igual aos 7 dias anteriores" / "igual a ontem até agora".
     *
     * @return array{text: string, direction: 'up'|'down'|null}
     */
    private static function change(int $delta, string $unit, string $label): array
    {
        $direction = [1 => 'up', -1 => 'down', 0 => null][$delta <=> 0];

        if ($direction === null) {
            // $label vem com o artigo ("os 7 dias anteriores", "ontem até agora"): "sobre os ..." com diferença, "aos ..." / "a ..." sem ela.
            return ['text' => 'igual '.(str_starts_with($label, 'os ') ? 'aos '.substr($label, 3) : 'a '.$label), 'direction' => null];
        }

        return ['text' => ($direction === 'up' ? "+{$delta}" : '−'.abs($delta)).$unit.' sobre '.$label, 'direction' => $direction];
    }

    /** A rotina de SLA grava a batida a cada minuto; sem batida nos últimos 3 minutos (ou nunca), os alertas podem estar parados. */
    private function schedulerStale(): bool
    {
        $beat = Cache::get(CheckSlaCommand::HEARTBEAT);

        // O Redis guarda número sem serializar e o devolve como texto: aceita `"1793…"` além de `1793…`.
        return ! is_numeric($beat) || now()->getTimestamp() - $beat > 180;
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
