@props(['rows', 'caption'])

@php
    // Barras horizontais finas, uma cor só (`chart-1`): o rótulo ao lado diz de quem é a barra. Rótulo e número em HTML (nunca abaixo de 12 px), barra em
    // `div` com ponta de 4 px (SVG esticado deformaria o canto). Cada linha é focável e nomeada ("Vendas: 6, 75% do total"); a dica abre com o mouse e com
    // o foco, fica enquanto o ponteiro está nela e fecha com Esc. A tabela dos dados fica em "Ver como tabela".
    $max = max(1, (int) collect($rows)->max('value'));
    $total = (int) collect($rows)->sum('value');
@endphp

<div {{ $attributes->class('pt-3') }}>
    <ul class="space-y-2" aria-label="{{ $caption }}">
        @foreach ($rows as $row)
            @php($share = $total > 0 ? (int) round($row['value'] / $total * 100) : 0)
            <li x-data="chartTip" class="relative">
                <div tabindex="0" role="img" aria-label="{{ $row['label'] }}: {{ $row['value'] }}, {{ $share }}% do total" x-on:mouseenter="show" x-on:mouseleave="hide" x-on:focus="show" x-on:blur="hide" x-on:keydown.escape.window.capture="escape" data-chart-row class="grid grid-cols-[8rem_1fr_3rem] items-center gap-3 rounded-sm text-sm">
                    <span class="truncate text-ink-2" aria-hidden="true">{{ $row['label'] }}</span>
                    <span class="h-2 w-full rounded-[4px] bg-line" aria-hidden="true">
                        <span class="block h-2 rounded-[4px] bg-chart-1" style="width: {{ $row['value'] > 0 ? max(1, round($row['value'] / $max * 100)) : 0 }}%; min-width: {{ $row['value'] > 0 ? '4px' : '0' }}"></span>
                    </span>
                    <span class="text-end tabular-nums text-ink" aria-hidden="true">{{ $row['value'] }}</span>
                </div>
                <span x-cloak x-show="tip" class="absolute bottom-full start-0 z-10 max-w-full truncate whitespace-nowrap rounded-md border border-line bg-surface px-2 py-1 text-xs leading-tight text-ink-2 shadow-[var(--shadow-2)]" aria-hidden="true"><span class="font-medium text-ink">{{ $row['label'] }}:</span> {{ $row['value'] }} · {{ $share }}% do total</span>
            </li>
        @endforeach
    </ul>
    <x-chart-table :caption="$caption">
        <thead><tr><th scope="col">Item</th><th scope="col">Quantidade</th><th scope="col">% do total</th></tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr><th scope="row">{{ $row['label'] }}</th><td>{{ $row['value'] }}</td><td>{{ $total > 0 ? (int) round($row['value'] / $total * 100) : 0 }}%</td></tr>
            @endforeach
        </tbody>
    </x-chart-table>
</div>
