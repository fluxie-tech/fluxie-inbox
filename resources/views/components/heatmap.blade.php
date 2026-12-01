@props(['rows', 'max', 'caption'])

@php
    // Mapa de calor próprio (HTML e CSS, sem biblioteca): a intensidade é `ink` misturado ao transparente, proporcional ao maior valor, e o traço `ok` na
    // base marca a hora dentro do horário de atendimento. Rótulos em 12 px; a grade tem largura mínima e rola na horizontal dentro do painel, nunca na página.
    // O desenho fica fora do leitor de tela, que lê a tabela equivalente.
    $columns = $rows[0]['cells'] ?? [];
    $grid = 'grid-template-columns: 2.5rem repeat('.max(count($columns) - 1, 1).', minmax(2rem, 1fr)) minmax(3rem, 1fr)';
@endphp

<div {{ $attributes }}>
    <div class="overflow-x-auto" data-testid="heatmap-scroll">
        <div class="space-y-1" aria-hidden="true">
            <div class="grid gap-1 text-xs text-ink-3" style="{{ $grid }}">
                <span></span>
                @foreach ($columns as $column)
                    <span class="text-center tabular-nums">{{ $column['hour'] }}</span>
                @endforeach
            </div>
            @foreach ($rows as $row)
                <div class="grid items-center gap-1" style="{{ $grid }}">
                    <span class="text-xs text-ink-3">{{ $row['day'] }}</span>
                    @foreach ($row['cells'] as $cell)
                        @php($percent = $cell['count'] > 0 ? 12 + (int) round($cell['count'] / max(1, $max) * 73) : 0)
                        <span
                            data-testid="heatmap-cell"
                            class="h-8 rounded-sm bg-muted"
                            style="background-image: linear-gradient(color-mix(in srgb, var(--color-ink) {{ $percent }}%, transparent), color-mix(in srgb, var(--color-ink) {{ $percent }}%, transparent));{{ $cell['business'] ? ' box-shadow: inset 0 -2px 0 var(--color-ok);' : '' }}"
                            title="{{ $row['day'] }} {{ $cell['hour'] }}: {{ $cell['count'] }} {{ $cell['count'] === 1 ? 'mensagem' : 'mensagens' }}"></span>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-3" aria-hidden="true">
        <span class="flex items-center gap-1.5">
            menos
            @foreach ([12, 35, 60, 85] as $step)
                <span class="size-3 rounded-sm" style="background-color: color-mix(in srgb, var(--color-ink) {{ $step }}%, transparent)"></span>
            @endforeach
            mais
        </span>
        <span class="flex items-center gap-1.5"><span class="h-3 w-4 rounded-sm bg-muted" style="box-shadow: inset 0 -2px 0 var(--color-ok)"></span>horário de atendimento</span>
    </div>

    <div class="sr-only">
        <table>
            <caption>{{ $caption }}</caption>
            <thead><tr><th scope="col">Dia</th>@foreach ($columns as $column)<th scope="col">{{ $column['hour'] }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr><th scope="row">{{ $row['day'] }}</th>@foreach ($row['cells'] as $cell)<td>{{ $cell['count'] }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
