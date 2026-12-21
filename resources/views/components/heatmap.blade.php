@props(['rows', 'max', 'caption'])

@php
    // Mapa de calor próprio (HTML e CSS, sem biblioteca): a cor é um dos seis tons `heat-0…5` (azul, do claro ao escuro), proporcional ao maior valor (zero é `heat-0`), e o traço `ok` na
    // base marca a hora dentro do horário de atendimento. Rótulos em 12 px; a grade encolhe até 19rem (cabe a 360 px) e, abaixo disso, rola na horizontal dentro do painel, nunca na página (a tabela dos dados fica em "Ver como tabela").
    // O desenho fica fora do leitor de tela; a tabela fica em "Ver como tabela".
    $columns = $rows[0]['cells'] ?? [];
    $grid = 'grid-template-columns: 2rem repeat('.max(count($columns) - 1, 1).', minmax(0, 1fr)) minmax(2.25rem, 1.6fr)';
    // O pico em texto: no celular as células têm uns 19 px e a cor sozinha não diz o número.
    $peak = collect($rows)->flatMap(fn (array $row): array => array_map(fn (array $cell): array => ['day' => $row['day'], 'hour' => $cell['hour'], 'count' => $cell['count']], $row['cells']))->sortByDesc('count')->first();
@endphp

<div {{ $attributes }} x-data="heatmapTap">
    @if ($peak !== null && $peak['count'] > 0)
        <p class="mb-2 text-sm text-ink-2" data-testid="heatmap-peak">Pico: <span class="font-semibold text-ink">{{ $peak['day'] }} {{ $peak['hour'] }}</span>, {{ $peak['count'] }} {{ $peak['count'] === 1 ? 'mensagem' : 'mensagens' }}</p>
    @endif
    {{-- Tocar numa célula escreve o valor dela embaixo (no toque não há dica de mouse); o leitor de tela tem "Ver como tabela". --}}
    <div class="overflow-x-auto" data-testid="heatmap-scroll" x-on:click="pick($event)">
        <div class="min-w-[19rem] space-y-1" aria-hidden="true">
            <div class="grid gap-0.5 text-xs text-ink-3 sm:gap-1" style="{{ $grid }}">
                <span></span>
                @foreach ($columns as $column)
                    <span class="text-center tabular-nums">@if (str_ends_with($column['hour'], 'h')){{ substr($column['hour'], 0, -1) }}<span class="max-sm:hidden">h</span>@else{{ $column['hour'] }}@endif</span>
                @endforeach
            </div>
            @foreach ($rows as $row)
                <div class="grid items-center gap-0.5 sm:gap-1" style="{{ $grid }}">
                    <span class="text-xs text-ink-3">{{ $row['day'] }}</span>
                    @foreach ($row['cells'] as $cell)
                        @php($level = $cell['count'] > 0 ? min(5, max(1, (int) ceil($cell['count'] / max(1, $max) * 5))) : 0)
                        <span
                            data-testid="heatmap-cell"
                            class="h-8 rounded-sm"
                            style="background-color: var(--color-heat-{{ $level }});{{ $cell['business'] ? ' box-shadow: inset 0 -2px 0 var(--color-ok);' : '' }}"
                            title="{{ $row['day'] }} {{ $cell['hour'] }}: {{ $cell['count'] }} {{ $cell['count'] === 1 ? 'mensagem' : 'mensagens' }}"></span>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>

    <p x-cloak x-show="picked !== ''" x-text="picked" class="mt-2 text-sm font-medium text-ink" aria-hidden="true" data-testid="heatmap-picked"></p>

    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-3" aria-hidden="true">
        <span class="flex items-center gap-1.5">
            pouco
            @foreach (range(0, 5) as $step)
                <span class="size-3 rounded-xs" style="background-color: var(--color-heat-{{ $step }})"></span>
            @endforeach
            muito
        </span>
        <span class="flex items-center gap-1.5"><span class="h-3 w-4 rounded-xs" style="background-color: var(--color-heat-0); box-shadow: inset 0 -2px 0 var(--color-ok)"></span>horário de atendimento</span>
    </div>

    <x-chart-table :caption="$caption">
            <thead><tr><th scope="col">Dia</th>@foreach ($columns as $column)<th scope="col">{{ $column['hour'] }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr><th scope="row">{{ $row['day'] }}</th>@foreach ($row['cells'] as $cell)<td>{{ $cell['count'] }}</td>@endforeach</tr>
                @endforeach
            </tbody>
    </x-chart-table>
</div>
