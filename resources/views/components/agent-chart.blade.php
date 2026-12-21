@props(['rows', 'slaSeconds', 'caption'])

@php
    // Mediana da 1ª resposta por atendente contra o SLA: barra fina em `chart-1` (uma cor só, o nome ao lado diz de quem é) de 0 até max(SLA x 1,5, maior
    // mediana) em passos de 5 min, com a marca `ok` no SLA. Acima do SLA o valor fica em `danger` com o texto "acima do SLA" (a cor nunca é a única pista).
    // Cada linha é focável e nomeada; a dica abre com o mouse e com o foco e fecha com Esc. Abaixo de sm o nome e o valor ficam numa linha e a trilha
    // na de baixo, para o nome nunca cobrir a barra. A linha pode ter `detail` (Relatórios: assumidos e encerrados) sob o nome. A tabela dos dados fica em "Ver como tabela".
    $step = 300;
    $scale = max(1, (int) ceil(max($slaSeconds * 1.5, (int) collect($rows)->max('seconds')) / $step) * $step);
    $pos = fn (int $seconds): float => round(min(100, $seconds / $scale * 100), 2);
    $sla = $pos($slaSeconds);
    $slaMinutes = intdiv($slaSeconds, 60);
    // Mesmo formato da tabela de desempenho; a comparação com o SLA é em segundos, sem arredondar.
    $duration = fn (int $seconds): string => \App\Livewire\Reports\Index::duration($seconds);
    $situation = fn (int $seconds): string => ($seconds > $slaSeconds ? 'acima' : 'dentro').' do SLA de '.$slaMinutes.' min';
@endphp

<div data-testid="agent-chart" {{ $attributes->class('pt-3') }}>
    <ul class="space-y-2" aria-label="{{ $caption }} (SLA {{ $slaMinutes }} min)">
        @foreach ($rows as $row)
            @php($above = $row['seconds'] !== null && $row['seconds'] > $slaSeconds)
            @php($summary = $row['name'].': '.($row['seconds'] === null ? 'sem resposta medida' : $duration($row['seconds']).', '.$situation($row['seconds'])).(isset($row['detail']) ? '; '.$row['detail'] : ''))
            <li x-data="chartTip" class="relative">
                <div tabindex="0" role="img" aria-label="{{ $summary }}" x-on:mouseenter="show" x-on:mouseleave="hide" x-on:focus="show" x-on:blur="hide" x-on:keydown.escape.window.capture="escape" data-chart-row class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 rounded-sm text-sm sm:grid-cols-[8rem_1fr_6.5rem]">
                    <span class="min-w-0" aria-hidden="true"><span class="block truncate text-ink-2">{{ $row['name'] }}</span>@if (isset($row['detail']))<span class="block truncate text-xs text-ink-3">{{ $row['detail'] }}</span>@endif</span>
                    <div class="relative order-last col-span-2 h-4 sm:order-none sm:col-span-1" aria-hidden="true">
                        <span class="absolute inset-x-0 top-1/2 h-2 -translate-y-1/2 rounded-[4px] bg-line"></span>
                        @if ($row['seconds'] !== null)
                            <span class="absolute top-1/2 h-2 -translate-y-1/2 rounded-[4px] bg-chart-1" style="width: {{ $pos($row['seconds']) }}%; min-width: {{ $row['seconds'] > 0 ? '4px' : '0' }}"></span>
                        @endif
                        <span data-testid="agent-sla-mark" class="absolute top-1/2 h-4 w-0.5 -translate-x-1/2 -translate-y-1/2 bg-ok" style="left: {{ $sla }}%"></span>
                    </div>
                    <span class="flex flex-col items-end leading-tight" aria-hidden="true">
                        <span class="tabular-nums {{ $above ? 'font-medium text-danger' : 'text-ink' }}">{{ $row['seconds'] === null ? '—' : $duration($row['seconds']) }}</span>
                        @if ($above)
                            <span class="text-xs text-danger">acima do SLA</span>
                        @endif
                    </span>
                </div>
                <span x-cloak x-show="tip" class="absolute bottom-full start-0 z-10 max-w-full truncate whitespace-nowrap rounded-md border border-line bg-surface px-2 py-1 text-xs leading-tight text-ink-2 shadow-[var(--shadow-2)]" aria-hidden="true">{{ $summary }}</span>
            </li>
        @endforeach
    </ul>
    <div class="mt-2 grid grid-cols-1 gap-3 text-xs text-ink-3 tabular-nums sm:grid-cols-[8rem_1fr_6.5rem]" aria-hidden="true">
        <span class="max-sm:hidden"></span>
        <div class="relative h-4">
            {{-- Perto do zero, o rótulo do SLA encosta nele e o "0" some, para não se sobreporem. Só o lado esquerdo colide: a escala é no mínimo SLA x 1,5, então o SLA nunca passa de 66,67 %. --}}
            @if ($sla >= 15)<span class="absolute left-0">0</span>@endif
            <span class="absolute whitespace-nowrap text-ok {{ $sla < 15 ? 'left-0' : '-translate-x-1/2' }}" @if ($sla >= 15) style="left: {{ $sla }}%" @endif>SLA {{ $slaMinutes }} min</span>
            <span class="absolute right-0 whitespace-nowrap">{{ intdiv($scale, 60) }} min</span>
        </div>
        <span class="max-sm:hidden"></span>
    </div>
    <x-chart-table :caption="$caption">
        <thead><tr><th scope="col">Atendente</th><th scope="col">1ª resposta mediana</th><th scope="col">Situação</th></tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr><th scope="row">{{ $row['name'] }}</th>@if ($row['seconds'] === null)<td>—</td><td>sem resposta medida</td>@else<td>{{ $duration($row['seconds']) }}</td><td>{{ $situation($row['seconds']) }}</td>@endif</tr>
            @endforeach
        </tbody>
    </x-chart-table>
</div>
