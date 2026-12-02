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
@endphp

<div data-testid="trend-chart" {{ $attributes }}>
    <div class="grid grid-cols-[2.5rem_1fr] gap-x-2" aria-hidden="true">
        <div class="relative h-48 text-xs text-ink-3 tabular-nums">
            @foreach (range(100, $low, -10) as $tick)
                <span class="absolute right-0 -translate-y-1/2" style="top: {{ $y($tick) }}%">{{ $tick }}%</span>
            @endforeach
        </div>
        <div class="relative h-48">
            <svg data-testid="trend-svg" class="size-full" viewBox="0 0 100 100" preserveAspectRatio="none" role="presentation">
                <rect x="0" y="{{ $y($target) }}" width="100" height="{{ 100 - $y($target) }}" style="fill: color-mix(in srgb, var(--color-ok) 14%, transparent)" />
                <line x1="0" x2="100" y1="{{ $y($target) }}" y2="{{ $y($target) }}" stroke="var(--color-ok)" stroke-width="1" vector-effect="non-scaling-stroke" />
                @if ($measured->count() > 1)
                    <polyline points="{{ $line }}" fill="none" stroke="var(--color-ink)" stroke-width="2" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                @endif
            </svg>
            @foreach ($measured as $point)
                @php($isBelow = $point['percent'] < $target)
                <span data-testid="trend-dot" class="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full {{ $isBelow ? 'bg-danger' : 'bg-ink' }}" style="left: {{ $x($point['i']) }}%; top: {{ $y($point['percent']) }}%" title="{{ $point['label'] }}: {{ round($point['percent']) }}%"></span>
            @endforeach
        </div>
        <span></span>
        <div class="relative mt-3 h-4 text-xs text-ink-3 tabular-nums">
            @foreach ($points as $i => $point)
                @if ($i === $count - 1 || ($i % $labelEvery === 0 && $count - 1 - $i >= $labelEvery))
                    <span @class(['absolute', '-translate-x-full' => $i === $count - 1 && $i > 0, '-translate-x-1/2' => $i > 0 && $i < $count - 1]) style="left: {{ $x($i) }}%">{{ $point['label'] }}</span>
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
