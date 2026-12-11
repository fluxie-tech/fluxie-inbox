@props(['points', 'target', 'caption'])

@php
    // Linha própria (SVG só para a geometria, sem texto, sem biblioteca): eixos, rótulos e pontos ficam em HTML posicionado em %, para o texto ficar em 12 px
    // em qualquer largura. Eixo de 100 % até um piso que desce para caber o menor valor (na dezena de baixo, menos 10; no máximo 70). Dia sem resposta
    // medida não tem ponto. O desenho fica fora do leitor de tela, que lê a tabela equivalente; a lista dos dias abaixo da meta fica visível.
    $values = array_filter(array_column($points, 'percent'), fn ($v) => $v !== null);
    $low = $values === [] ? 70 : max(0, min(70, (int) floor(min($values) / 10) * 10 - 10));
    $count = count($points);
    $x = fn (int $i): float => round($count > 1 ? $i / ($count - 1) * 100 : 50, 2);
    $y = fn (float $percent): float => round(100 - (max($low, min(100, $percent)) - $low) / (100 - $low) * 100, 2);
    $measured = collect($points)->map(fn (array $point, int $i) => $point['percent'] === null ? null : ['i' => $i, ...$point])->filter()->values();
    $below = $measured->filter(fn (array $point): bool => $point['percent'] < $target);
    $line = $measured->map(fn (array $point): string => round($x($point['i']), 2).','.round($y($point['percent']), 2))->implode(' ');
    $labelEvery = max(1, (int) ceil($count / 8));
    $narrowEvery = max(1, (int) ceil($count / 3));
    // Para o crosshair (mouse, toque e setas): a posição de cada dia em % do gráfico, o dia e o valor.
    $days = collect($points)->map(fn (array $point, int $i): array => ['x' => $x($i), 'y' => $point['percent'] === null ? 0 : $y($point['percent']), 'label' => $point['label'], 'percent' => $point['percent']])->all();
    $last = $measured->last();
@endphp

<div data-testid="trend-chart" x-data="trendCrosshair" data-days="{{ json_encode($days) }}" data-target="{{ $target }}" {{ $attributes }}>
    <div class="grid grid-cols-[2.5rem_1fr] gap-x-2">
        <div class="relative h-48 text-xs text-ink-3 tabular-nums" aria-hidden="true">
            @foreach (range(100, $low, -10) as $tick)
                <span class="absolute right-0 -translate-y-1/2" style="top: {{ $y($tick) }}%">{{ $tick }}%</span>
            @endforeach
        </div>
        {{-- O gráfico é um controle deslizante (APG slider): as setas, Home e End andam entre os dias medidos e o leitor de tela lê dia e valor, os mesmos da tabela. Mouse e toque escolhem o dia mais perto; Esc esconde o balão. --}}
        <div x-ref="plot" x-on:pointermove="point" x-on:pointerdown="point" x-on:pointerleave="leave" x-on:pointerdown.outside="hide" x-on:focus="focus" x-on:blur="hide" x-on:keydown="key" tabindex="0" role="slider" aria-label="{{ $caption }}" aria-orientation="horizontal" aria-valuemin="0" aria-valuemax="{{ $count - 1 }}" @if ($last) aria-valuenow="{{ $last['i'] }}" aria-valuetext="{{ $last['label'] }}: {{ round($last['percent']) }}%, {{ $last['percent'] < $target ? 'abaixo da meta' : 'na meta' }}" @endif x-bind:aria-valuenow="index" x-bind:aria-valuetext="text" class="relative h-48 cursor-crosshair touch-pan-y rounded-sm">
            <svg data-testid="trend-svg" class="size-full" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <rect x="0" y="{{ $y($target) }}" width="100" height="{{ 100 - $y($target) }}" style="fill: color-mix(in srgb, var(--color-ok) 14%, transparent)" />
                <line x1="0" x2="100" y1="{{ $y($target) }}" y2="{{ $y($target) }}" stroke="var(--color-ok)" stroke-width="1" vector-effect="non-scaling-stroke" />
                @if ($measured->count() > 1)
                    <polyline points="{{ $line }}" fill="none" stroke="var(--color-ink)" stroke-width="2" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                @endif
            </svg>
            @foreach ($measured as $point)
                @php($isBelow = $point['percent'] < $target)
                <span data-testid="trend-dot" class="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full {{ $isBelow ? 'bg-danger' : 'bg-ink' }}" style="left: {{ $x($point['i']) }}%; top: {{ $y($point['percent']) }}%" aria-hidden="true"></span>
            @endforeach
            <div x-cloak x-show="shown" class="pointer-events-none absolute inset-0" aria-hidden="true">
                <span class="absolute inset-y-0 w-px -translate-x-1/2 bg-ink-3" x-bind:style="lineStyle"></span>
                <span class="absolute size-4 -translate-x-1/2 -translate-y-1/2 rounded-full border-2" x-bind:class="below ? 'border-danger' : 'border-ink'" x-bind:style="markStyle"></span>
                <span class="absolute z-10 whitespace-nowrap rounded-md border border-line bg-surface px-2 py-1 text-xs leading-tight shadow-[var(--shadow-2)]" x-bind:style="tipStyle">
                    <span class="block font-medium text-ink" x-text="tipDay"></span>
                    <span class="block tabular-nums" x-bind:class="below ? 'text-danger' : 'text-ink-2'" x-text="tipValue"></span>
                    <span class="block text-danger" x-show="below">abaixo da meta</span>
                </span>
            </div>
        </div>
        <span></span>
        <div class="relative mt-3 h-4 text-xs text-ink-3 tabular-nums" aria-hidden="true">
            @foreach ($points as $i => $point)
                {{-- Abaixo de sm o gráfico fica estreito: uns quatro rótulos no máximo, para as datas não se sobreporem. --}}
                @php($isLast = $i === $count - 1)
                @php($wide = $isLast || ($i % $labelEvery === 0 && $count - 1 - $i >= $labelEvery))
                @php($narrow = $isLast || ($i % $narrowEvery === 0 && $count - 1 - $i >= $narrowEvery))
                @if ($wide || $narrow)
                    <span @class(['absolute', 'max-sm:hidden' => ! $narrow, 'sm:hidden' => ! $wide, '-translate-x-full' => $isLast && $i > 0, '-translate-x-1/2' => $i > 0 && ! $isLast]) style="left: {{ $x($i) }}%">{{ $point['label'] }}</span>
                @endif
            @endforeach
        </div>
    </div>

    <p data-testid="trend-below" class="mt-3 text-xs text-ink-2">
        @if ($below->isEmpty())
            Todos os dias na meta ou acima.
        @else
            <span class="font-medium text-danger">Abaixo da meta:</span> {{ $below->map(fn (array $point): string => $point['label'].' ('.round($point['percent']).'%)')->implode(', ') }}
        @endif
    </p>

    <div class="sr-only">
        <table>
            <caption>{{ $caption }} (meta {{ $target }}%)</caption>
            <thead><tr><th scope="col">Dia</th><th scope="col">Cumprido</th><th scope="col">Situação</th></tr></thead>
            <tbody>
                @foreach ($points as $point)
                    <tr data-day="{{ $point['day'] }}"><th scope="row">{{ $point['label'] }}</th>@if ($point['percent'] === null)<td>sem resposta medida</td><td></td>@else<td>{{ round($point['percent']) }}%</td><td>{{ $point['percent'] < $target ? 'abaixo da meta' : 'na meta' }}</td>@endif</tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
