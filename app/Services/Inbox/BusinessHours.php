<?php

namespace App\Services\Inbox;

use App\Models\BusinessHour;
use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;

use function abs;
use function array_fill_keys;
use function array_key_last;
use function array_map;
use function count;
use function explode;
use function implode;
use function is_string;
use function max;
use function sprintf;

/**
 * Horário de funcionamento: "está aberto agora?", "quando abre de novo?" e o texto do horário para mensagens.
 *
 * Sem nenhuma faixa cadastrada o atendimento conta como sempre aberto (falha segura: nada é respondido nem marcado).
 *
 * shortcut: a faixa vale só dentro do mesmo dia (não cruza a meia-noite); subir quando houver turno noturno.
 */
class BusinessHours
{
    /** Ordem de exibição: segunda a domingo. */
    private const DISPLAY_ORDER = [1, 2, 3, 4, 5, 6, 0];

    private const NAMES = [0 => 'domingo', 1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado'];

    private const LONG_NAMES = [0 => 'domingo', 1 => 'segunda-feira', 2 => 'terça-feira', 3 => 'quarta-feira', 4 => 'quinta-feira', 5 => 'sexta-feira', 6 => 'sábado'];

    /** Quantos dias à frente procurar a próxima abertura (cobre feriados emendados e recesso longo: 366 dias). */
    private const LOOKAHEAD_DAYS = 366;

    /** @var array<int, list<BusinessHour>>|null faixas já lidas por `snapshot()` */
    private ?array $windowsMemo = null;

    /** @var array<string, true>|null feriados (`Y-m-d`) já lidos por `snapshot()` */
    private ?array $holidaysMemo = null;

    /** Uma cópia que lê as faixas e os feriados uma vez só, para uma rotina que decide centenas de chamados; vale só por esta rodada. */
    public function snapshot(): static
    {
        $copy = clone $this;
        $copy->windowsMemo = $this->windows();
        $copy->holidaysMemo = $this->holidays();

        return $copy;
    }

    public function isOpen(CarbonInterface $at): bool
    {
        $windows = $this->windows();

        if ($windows === []) {
            return true;
        }

        $local = $this->local($at);
        $holidays = $this->holidays();

        $time = $local->format('H:i:s');

        foreach ($this->windowsOn($local, $windows, $holidays) as $window) {
            if ($window->opens_at <= $time && $time < $window->closes_at) {
                return true;
            }
        }

        return false;
    }

    public function nextOpening(CarbonInterface $at): ?CarbonImmutable
    {
        $windows = $this->windows();

        if ($windows === []) {
            return null;
        }

        $local = $this->local($at);
        $holidays = $this->holidays();

        for ($d = 0; $d <= self::LOOKAHEAD_DAYS; $d++) {
            $day = $local->startOfDay()->addDays($d);

            foreach ($this->windowsOn($day, $windows, $holidays) as $window) {
                $opening = $day->setTimeFromTimeString($window->opens_at);

                if ($opening->greaterThan($local)) {
                    return $opening;
                }
            }
        }

        return null;
    }

    /** "hoje às 13h", "amanhã às 8h", "segunda-feira às 8h30", "terça-feira, 5/1, às 8h" (a partir de 7 dias); vazio quando não há faixa. */
    public function nextOpeningLabel(CarbonInterface $at): string
    {
        $next = $this->nextOpening($at);

        return $next === null ? '' : $this->whenLabel($next, $at);
    }

    /** O instante `$at` como "hoje às 10h20", "amanhã às 8h10" ou "segunda-feira às 8h30", visto de `$now`; a 7 dias ou mais (para a frente ou para trás) o dia e o mês entram: "terça-feira, 5/1, às 8h". No fuso de exibição. */
    public function whenLabel(CarbonInterface $at, CarbonInterface $now): string
    {
        $local = $this->local($at);
        $days = (int) $this->local($now)->startOfDay()->diffInDays($local->startOfDay());
        $when = match (true) {
            $days === 0 => 'hoje',
            $days === 1 => 'amanhã',
            abs($days) >= 7 => self::LONG_NAMES[$local->dayOfWeek].', '.$local->format('j/n').',',
            default => self::LONG_NAMES[$local->dayOfWeek],
        };

        return $when.' às '.$this->hour($local->format('H:i:s'));
    }

    /**
     * O instante em que se completam `$seconds` segundos de expediente a partir de `$from`. Fora do expediente (fechado, feriado)
     * a conta começa na próxima abertura; esgotar uma faixa exata vence no fechamento dela. Sem nenhuma faixa cadastrada o
     * atendimento conta como sempre aberto e os segundos são somados direto. Devolve no fuso do banco.
     *
     * shortcut: passados os 366 dias de busca devolve o fim da última faixa vista, sem somar o resto; subir se um calendário
     * ficar tão vazio (um erro de cadastro) a ponto de importar.
     */
    public function addBusinessSeconds(CarbonInterface $from, int $seconds): CarbonImmutable
    {
        $windows = $this->windows();
        $cursor = $this->local($from);
        $databaseTimezone = config()->string('app.timezone');

        if ($windows === []) {
            return $cursor->addSeconds($seconds)->setTimezone($databaseTimezone);
        }

        $holidays = $this->holidays();
        $left = $seconds;
        $reached = $cursor;

        for ($d = 0; $d <= self::LOOKAHEAD_DAYS; $d++) {
            $day = $cursor->startOfDay()->addDays($d);

            foreach ($this->windowsOn($day, $windows, $holidays) as $window) {
                $begin = $day->setTimeFromTimeString($window->opens_at)->max($cursor);
                $end = $day->setTimeFromTimeString($window->closes_at);
                $available = $end->getTimestamp() - $begin->getTimestamp();

                if ($available <= 0) {
                    continue;
                }

                if ($left <= $available) {
                    return $begin->addSeconds($left)->setTimezone($databaseTimezone);
                }

                $left -= $available;
                $reached = $end;
            }
        }

        return $reached->setTimezone($databaseTimezone);
    }

    /**
     * Quantos segundos de expediente (faixas da semana, sem os feriados que fecham) há entre `$from` e `$to`; a conta inversa do
     * `addBusinessSeconds`, sem o limite de 366 dias. `$to` não depois de `$from` dá 0; sem nenhuma faixa cadastrada o atendimento
     * conta como sempre aberto e vale a diferença simples. Faixas do mesmo dia não se sobrepõem (o cadastro recusa), então somar cada uma não conta em dobro.
     */
    public function businessSecondsBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        $start = $this->local($from);
        $end = $this->local($to);

        if ($end <= $start) {
            return 0;
        }

        $windows = $this->windows();

        if ($windows === []) {
            return $end->getTimestamp() - $start->getTimestamp();
        }

        $holidays = $this->holidays();
        $total = 0;

        for ($day = $start->startOfDay(); $day <= $end; $day = $day->addDay()) {
            foreach ($this->windowsOn($day, $windows, $holidays) as $window) {
                $begin = $day->setTimeFromTimeString($window->opens_at)->max($start);
                $finish = $day->setTimeFromTimeString($window->closes_at)->min($end);

                $total += max(0, $finish->getTimestamp() - $begin->getTimestamp());
            }
        }

        return $total;
    }

    /** "de segunda a sexta, das 8h às 12h e das 13h às 18h; sábado, das 8h às 12h". */
    public function summary(): string
    {
        $windows = $this->windows();
        $runs = [];
        $previousHadWindows = false;

        // Dias vizinhos com as mesmas faixas viram um trecho; um dia sem faixa interrompe o trecho.
        foreach (self::DISPLAY_ORDER as $weekday) {
            $list = $windows[$weekday] ?? [];

            if ($list === []) {
                $previousHadWindows = false;

                continue;
            }

            $signature = implode(' e ', array_map(
                fn (BusinessHour $w): string => 'das '.$this->hour($w->opens_at).' às '.$this->hour($w->closes_at),
                $list,
            ));
            $last = array_key_last($runs);

            if ($previousHadWindows && $last !== null && $runs[$last]['signature'] === $signature) {
                $runs[$last]['days'][] = $weekday;
                $previousHadWindows = true;

                continue;
            }

            $runs[] = ['signature' => $signature, 'days' => [$weekday]];
            $previousHadWindows = true;
        }

        return implode('; ', array_map(fn (array $run): string => $this->days($run['days']).', '.$run['signature'], $runs));
    }

    /** @return array<int, list<BusinessHour>> faixas por dia da semana, em ordem de abertura */
    private function windows(): array
    {
        if ($this->windowsMemo !== null) {
            return $this->windowsMemo;
        }

        $byDay = [];

        foreach (BusinessHour::query()->orderBy('opens_at')->get() as $window) {
            $byDay[$window->weekday][] = $window;
        }

        return $byDay;
    }

    /** @return array<string, true> datas `Y-m-d` que fecham, como conjunto */
    private function holidays(): array
    {
        return $this->holidaysMemo ?? array_fill_keys(
            Holiday::query()->where('closes', true)->pluck('date')->map(fn (mixed $d): string => $d instanceof CarbonInterface ? $d->toDateString() : (is_string($d) ? $d : ''))->all(),
            true,
        );
    }

    /**
     * As faixas de `$day` (dia local): nenhuma em feriado que fecha, senão as da semana.
     *
     * @param  array<int, list<BusinessHour>>  $windows
     * @param  array<string, true>  $holidays
     * @return list<BusinessHour>
     */
    private function windowsOn(CarbonImmutable $day, array $windows, array $holidays): array
    {
        return isset($holidays[$day->toDateString()]) ? [] : ($windows[$day->dayOfWeek] ?? []);
    }

    private function local(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone(config()->string('app.display_timezone'));
    }

    private function hour(string $time): string
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $m === 0 ? $h.'h' : sprintf('%dh%02d', $h, $m);
    }

    /** @param  list<int>  $days */
    private function days(array $days): string
    {
        $names = array_map(fn (int $d): string => self::NAMES[$d], $days);

        return match (count($names)) {
            1, 2 => implode(' e ', $names),
            default => 'de '.Arr::first($names).' a '.Arr::last($names),
        };
    }
}
