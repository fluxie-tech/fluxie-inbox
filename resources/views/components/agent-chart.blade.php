@props(['rows', 'slaSeconds', 'caption'])

@php
    // Mediana da 1ª resposta por atendente contra o SLA: trilha de 0 até max(SLA x 1,5, maior mediana) em passos de 5 min, marca `ok` no SLA, linha entre o
    // ponto e a marca; acima do SLA, ponto e valor em `danger` e o texto "acima do SLA" (a cor nunca é a única pista). Texto em HTML, desenho fora do leitor
    // de tela, que lê a tabela equivalente. Sem mediana: traço e nenhum ponto.
    $step = 300;
    $scale = max(1, (int) ceil(max($slaSeconds * 1.5, (int) collect($rows)->max('seconds')) / $step) * $step);
    $pos = fn (int $seconds): float => round(min(100, $seconds / $scale * 100), 2);
    $sla = $pos($slaSeconds);
    $minutes = fn (int $seconds): string => number_format($seconds / 60, 1, ',', '.').' min';
@endphp

<div data-testid="agent-chart" {{ $attributes }}>
    <div class="space-y-2" aria-hidden="true">
        @foreach ($rows as $row)
            @php($above = $row['seconds'] !== null && $row['seconds'] > $slaSeconds)
            <div class="grid grid-cols-[8rem_1fr_6.5rem] items-center gap-3 text-sm">
                <span class="truncate text-ink-2" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                <div class="relative h-6">
                    <span class="absolute inset-x-0 top-1/2 h-px bg-line"></span>
                    <span data-testid="agent-sla-mark" class="absolute top-1/2 h-4 w-0.5 -translate-x-1/2 -translate-y-1/2 bg-ok" style="left: {{ $sla }}%"></span>
                    @if ($row['seconds'] !== null)
                        @php($dot = $pos($row['seconds']))
                        <span class="absolute top-1/2 h-0.5 -translate-y-1/2 {{ $above ? 'bg-danger' : 'bg-ink-3' }}" style="left: {{ min($dot, $sla) }}%; width: {{ abs($dot - $sla) }}%"></span>
                        <span data-testid="agent-dot" class="absolute top-1/2 size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full {{ $above ? 'bg-danger' : 'bg-ink' }}" style="left: {{ $dot }}%"></span>
                    @endif
                </div>
                <span class="flex flex-col items-end leading-tight">
                    <span data-testid="agent-value" class="tabular-nums {{ $above ? 'font-medium text-danger' : 'text-ink' }}">{{ $row['seconds'] === null ? '—' : $minutes($row['seconds']) }}</span>
                    @if ($above)
                        <span class="text-xs text-danger">acima do SLA</span>
                    @endif
                </span>
            </div>
        @endforeach
        <div class="grid grid-cols-[8rem_1fr_6.5rem] gap-3 text-xs text-ink-3 tabular-nums">
            <span></span>
            <div class="relative h-4">
                <span class="absolute left-0">0</span>
                <span class="absolute -translate-x-1/2 text-ok" style="left: {{ $sla }}%">SLA {{ intdiv($slaSeconds, 60) }} min</span>
                <span class="absolute right-0">{{ intdiv($scale, 60) }} min</span>
            </div>
            <span></span>
        </div>
    </div>

    <table class="sr-only">
        <caption>{{ $caption }} (SLA {{ intdiv($slaSeconds, 60) }} min)</caption>
        <thead><tr><th scope="col">Atendente</th><th scope="col">Mediana</th><th scope="col">Situação</th></tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr><th scope="row">{{ $row['name'] }}</th>@if ($row['seconds'] === null)<td>—</td><td>sem resposta medida</td>@else<td>{{ $minutes($row['seconds']) }}</td><td>{{ $row['seconds'] > $slaSeconds ? 'acima do SLA' : 'dentro do SLA' }}</td>@endif</tr>
            @endforeach
        </tbody>
    </table>
</div>
