<div>
    @if ($item !== null)
        @php
            $breached = $counts['breached'];
            $badge = $breached.($breached === 1 ? ' atrasada' : ' atrasadas');
        @endphp
        {{-- O `aria-label` é o nome do link com o menu aberto ou recolhido: começa pelo texto visível (WCAG 2.5.3). --}}
        <flux:sidebar.item :href="route($item->route)" :current="$current" :aria-current="$current ? 'page' : null" aria-label="{{ $breached > 0 ? $item->label.' '.$badge : $item->label }}" wire:navigate>
            {{-- Recolhido, o selo de texto não cabe: o número vai sobre o ícone. --}}
            <x-slot:icon>
                <flux:icon :icon="$item->icon" class="size-4" />
                @if ($breached > 0)
                    <span data-test="sla-badge-collapsed" aria-hidden="true" class="absolute -top-2 start-2.5 hidden min-w-4 rounded-full bg-danger px-1 text-center text-xs leading-4 font-semibold tabular-nums text-surface in-data-flux-sidebar-collapsed-desktop:block">{{ $breached > 99 ? '99+' : $breached }}</span>
                @endif
            </x-slot:icon>
            @if ($breached > 0)
                <x-slot:icon-trailing>
                    <span data-test="sla-badge" class="shrink-0 rounded-xs bg-danger-soft px-1.5 text-xs leading-5 font-semibold whitespace-nowrap tabular-nums text-danger in-data-flux-sidebar-collapsed-desktop:hidden"><span x-data="countTo" data-count-to="{{ $breached }}"><span data-count-live wire:ignore>{{ $breached }}</span></span> {{ $breached === 1 ? 'atrasada' : 'atrasadas' }}</span>
                </x-slot:icon-trailing>
            @endif
            {{ $item->label }}
        </flux:sidebar.item>
    @endif
</div>
