@props(['label', 'value' => null, 'note' => null, 'tone' => null])

@php
    $valueTone = match ($tone) {
        null => 'text-ink',
        'danger' => 'text-danger',
        'muted' => 'text-ink-3',
        default => throw new \InvalidArgumentException('x-stat: tom desconhecido "'.$tone.'".'),
    };
@endphp

{{-- Número de resumo (rótulo, valor e nota) dentro de um `dl`. Próprio porque o `flux:stat` é do Flux Pro; imita o desenho dele. --}}
<div data-stat {{ $attributes->class('rounded-xl border border-line bg-surface p-4') }}>
    <dt class="text-xs text-ink-3">{{ $label }}</dt>
    <dd class="mt-1">
        <span data-stat-value class="tabular-nums text-2xl font-medium {{ $valueTone }}">{{ $value }}{{ $slot }}</span>
        @if ($note || isset($noteSlot))
            <span data-stat-note class="block text-xs text-ink-3">{{ $note }}{{ $noteSlot ?? '' }}</span>
        @endif
    </dd>
</div>
