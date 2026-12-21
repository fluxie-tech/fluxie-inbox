@props(['label', 'value' => null, 'note' => null, 'tone' => null, 'trend' => null, 'better' => null])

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
        <span data-stat-value class="tabular-nums text-2xl font-semibold {{ $valueTone }}">@if ($value !== null)<span x-data="countTo" data-count-to="{{ $value }}"><span data-count-live aria-hidden="true" wire:ignore>{{ $value }}</span><span class="sr-only">{{ $value }}</span></span>@endif{{ $slot }}</span>
        @if ($note || isset($noteSlot))
            <span data-stat-note class="flex items-center gap-1 text-xs text-ink-3">
                @if ($trend === 'up' || $trend === 'down')
                    <flux:icon :name="$trend === 'up' ? 'arrow-up' : 'arrow-down'" variant="micro" class="size-3 shrink-0" aria-hidden="true" />
                @endif
                {{-- A seta só diz o sentido; `better` diz se é bom, em texto e cor (nunca só a cor): mediana que sobe é pior, SLA que sobe é melhor. --}}
                @if ($better !== null)
                    <span data-stat-judgement @class(['font-semibold', 'text-ok' => $better, 'text-danger' => ! $better])>{{ $better ? 'melhor' : 'pior' }} ·</span>
                @endif
                <span>{{ $note }}{{ $noteSlot ?? '' }}</span>
            </span>
        @endif
    </dd>
</div>
