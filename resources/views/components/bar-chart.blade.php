@props(['rows', 'caption'])

@php
    // Barras horizontais finas, uma cor só (`chart-1`): o rótulo ao lado diz de quem é a barra. Rótulo e número em HTML (nunca abaixo de 12 px), barra em
    // `div` com ponta de 4 px (SVG esticado deformaria o canto). Cada linha é focável e nomeada ("Vendas: 6, 75% do total"); a dica abre com o mouse e com
    // o foco, fica enquanto o ponteiro está nela e fecha com Esc. A tabela visível dos dados vem na tarefa 68b.
    $max = max(1, (int) collect($rows)->max('value'));
    $total = (int) collect($rows)->sum('value');
@endphp

<div {{ $attributes->class('pt-4') }}>
    <ul class="space-y-2" aria-label="{{ $caption }}">
        @foreach ($rows as $row)
            @php($share = $total > 0 ? (int) round($row['value'] / $total * 100) : 0)
            <li x-data="{ tip: false }" class="relative">
                <div tabindex="0" role="img" aria-label="{{ $row['label'] }}: {{ $row['value'] }}, {{ $share }}% do total" x-on:mouseenter="tip = true" x-on:mouseleave="tip = false" x-on:focus="tip = true" x-on:blur="tip = false" x-on:keydown.escape="if (tip) { tip = false; $event.stopPropagation() }" class="grid grid-cols-[8rem_1fr_3rem] items-center gap-3 rounded-sm text-sm">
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
</div>
