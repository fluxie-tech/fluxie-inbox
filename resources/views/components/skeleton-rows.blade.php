@props(['rows' => 5, 'shape' => 'list'])

{{-- Só aparece durante o carregamento (o chamador põe wire:loading.delay); escondido do leitor de tela. O brilho é do app.css (.skeleton), parado em reduced-motion. --}}
<div data-skeleton aria-hidden="true" {{ $attributes->class(['w-full', 'space-y-3 p-3' => $shape === 'list', 'grid gap-3 sm:grid-cols-2 lg:grid-cols-4' => $shape === 'stats', 'space-y-4' => $shape === 'cards']) }}>
    @if ($shape === 'stats')
        @for ($i = 0; $i < 4; $i++)
            <div class="rounded-xl border border-line bg-surface p-4">
                <div class="skeleton h-3 w-2/3"></div>
                <div class="skeleton mt-3 h-7 w-1/3"></div>
                <div class="skeleton mt-3 h-3 w-1/2"></div>
            </div>
        @endfor
    @elseif ($shape === 'cards')
        @for ($i = 0; $i < $rows; $i++)
            <div class="skeleton h-40 rounded-lg"></div>
        @endfor
    @elseif ($shape === 'table')
        @for ($i = 0; $i < $rows; $i++)
            <div data-skeleton-row class="flex h-11 items-center gap-4 border-b border-line px-4 last:border-b-0">
                <div class="skeleton h-3 w-1/6"></div>
                <div class="skeleton h-3 w-1/4"></div>
                <div class="skeleton h-3 w-1/3"></div>
                <div class="skeleton hidden h-3 w-1/6 sm:block"></div>
            </div>
        @endfor
    @else
        @for ($i = 0; $i < $rows; $i++)
            <div data-skeleton-row class="flex items-center gap-3">
                <div class="skeleton size-8 shrink-0 rounded-full"></div>
                <div class="flex-1 space-y-2">
                    <div class="skeleton h-3 w-2/3"></div>
                    <div class="skeleton h-3 w-1/3"></div>
                </div>
            </div>
        @endfor
    @endif
</div>
