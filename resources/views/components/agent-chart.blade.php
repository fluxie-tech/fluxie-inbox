@props(['rows', 'slaSeconds', 'caption'])

@php
    // Mediana da 1ª resposta por atendente contra o SLA: trilha de 0 até max(SLA x 1,5, maior mediana) em passos de 5 min, marca `ok` no SLA, linha entre o
    // ponto e a marca; acima do SLA, ponto e valor em `danger` e o texto "acima do SLA" (a cor nunca é a única pista). Texto em HTML, desenho fora do leitor
    // de tela, que lê a tabela equivalente. Sem mediana: traço e nenhum ponto.
    $step = 300;
    $scale = max(1, (int) ceil(max($slaSeconds * 1.5, (int) collect($rows)->max('seconds')) / $step) * $step);
    $pos = fn (int $seconds): float => round(min(100, $seconds / $scale * 100), 2);
    $sla = $pos($slaSeconds);
    // Mesmo formato da tabela de desempenho; a comparação com o SLA é em segundos, sem arredondar.
    $duration = fn (int $seconds): string => \App\Livewire\Reports\Index::duration($seconds);
    // Centro do ponto e da marca dentro da trilha (ponto de 10 px, marca de 2 px), mesmo em 0 % e 100 %.
    $inside = fn (float $percent): string => 'clamp(6px, '.$percent.'%, calc(100% - 6px))';
@endphp

<div data-testid="agent-chart" {{ $attributes }}>
    <div class="space-y-2" aria-hidden="true">
        @foreach ($rows as $row)
            @php($above = $row['seconds'] !== null && $row['seconds'] > $slaSeconds)
            {{-- Abaixo de sm a trilha ocupa a linha de baixo, inteira: com o nome e o valor ao lado ela ficava com 20 px. --}}
            <div class="grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-1 text-sm sm:grid-cols-[8rem_1fr_6.5rem]">
                <span class="truncate text-ink-2" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                <div class="relative order-last col-span-2 h-6 sm:order-none sm:col-span-1">
                    <span class="absolute inset-x-0 top-1/2 h-px bg-line"></span>
                    <span data-testid="agent-sla-mark" class="absolute top-1/2 h-4 w-0.5 -translate-x-1/2 -translate-y-1/2 bg-ok" style="left: {{ $inside($sla) }}"></span>
                    @if ($row['seconds'] !== null)
                        @php($dot = $pos($row['seconds']))
                        <span class="absolute top-1/2 h-0.5 -translate-y-1/2 {{ $above ? 'bg-danger' : 'bg-ink-3' }}" style="left: {{ min($dot, $sla) }}%; width: {{ abs($dot - $sla) }}%"></span>
                        <span data-testid="agent-dot" class="absolute top-1/2 size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full {{ $above ? 'bg-danger' : 'bg-ink' }}" style="left: {{ $inside($dot) }}"></span>
                    @endif
                </div>
                <span class="flex flex-col items-end leading-tight">
                    <span data-testid="agent-value" class="tabular-nums {{ $above ? 'font-medium text-danger' : 'text-ink' }}">{{ $row['seconds'] === null ? '—' : $duration($row['seconds']) }}</span>
                    @if ($above)
                        <span class="text-xs text-danger">acima do SLA</span>
                    @endif
                </span>
            </div>
        @endforeach
        <div class="grid grid-cols-1 gap-3 text-xs text-ink-3 tabular-nums sm:grid-cols-[8rem_1fr_6.5rem]">
            <span class="max-sm:hidden"></span>
            <div class="relative h-4">
                {{-- Perto do zero, o rótulo do SLA encosta nele e o "0" some, para não se sobreporem. Só o lado esquerdo colide: a escala é no mínimo SLA x 1,5, então o SLA nunca passa de 66,67 %. --}}
                @if ($sla >= 15)<span data-testid="axis-zero" class="absolute left-0">0</span>@endif
                <span data-testid="axis-sla" class="absolute whitespace-nowrap text-ok {{ $sla < 15 ? 'left-0' : '-translate-x-1/2' }}" @if ($sla >= 15) style="left: {{ $sla }}%" @endif>SLA {{ intdiv($slaSeconds, 60) }} min</span>
                <span data-testid="axis-max" class="absolute right-0 whitespace-nowrap">{{ intdiv($scale, 60) }} min</span>
            </div>
            <span class="max-sm:hidden"></span>
        </div>
    </div>

    {{-- sr-only direto numa <table> não se esconde (a tabela ignora a altura de 1 px e estica a página, soltando a barra lateral sticky): o wrapper é que se esconde --}}
    <div class="sr-only">
        <table>
            <caption>{{ $caption }} (SLA {{ intdiv($slaSeconds, 60) }} min)</caption>
            <thead><tr><th scope="col">Atendente</th><th scope="col">Mediana</th><th scope="col">Situação</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr><th scope="row">{{ $row['name'] }}</th>@if ($row['seconds'] === null)<td>—</td><td>sem resposta medida</td>@else<td>{{ $duration($row['seconds']) }}</td><td>{{ $row['seconds'] > $slaSeconds ? 'acima do SLA' : 'dentro do SLA' }}</td>@endif</tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
