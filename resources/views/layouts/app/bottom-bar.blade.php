{{-- Barra inferior do celular (68 px, abaixo de `lg`): Fila, Contatos, Histórico e Mais. Some dentro da conversa (app.css) e fica sob as folhas. --}}
@php
    $nav = app(\App\Support\Navigation::class);
    $more = $nav->more(auth()->user());
    $moreActive = collect($more)->contains(fn (\App\Support\NavItem $item): bool => $nav->isCurrent($item));
    $destinations = array_filter($nav->primary(auth()->user()), fn (\App\Support\NavItem $item): bool => in_array($item->route, ['contatos', 'historico'], true));
@endphp

<nav aria-label="Navegação principal" data-bottom-bar class="fixed inset-x-0 bottom-0 z-30 grid h-(--bottom-bar-h) grid-cols-4 border-t border-line bg-surface ps-[env(safe-area-inset-left)] pe-[env(safe-area-inset-right)] pb-[env(safe-area-inset-bottom)] lg:hidden">
    {{-- A Fila é o mesmo componente do menu lateral, os dois em `lazy`: só carrega a cópia que está à vista, então nenhuma tela conta duas vezes. --}}
    <livewire:navigation.queue-item bar lazy :current="request()->routeIs('inbox')" />

    @foreach ($destinations as $item)
        <x-bottom-bar.item :href="route($item->route)" :icon="$item->icon" :label="$item->label" :current="$nav->isCurrent($item)" />
    @endforeach

    <flux:modal.trigger name="more">
        <x-bottom-bar.item icon="ellipsis-horizontal" label="Mais" :current="$moreActive" aria-haspopup="dialog" />
    </flux:modal.trigger>
</nav>

<flux:modal name="more" class="w-[480px] max-w-[calc(100vw-2rem)] inbox-modal sheet">
    <div class="space-y-3" x-data="inboxModal">
        <flux:heading level="2" size="lg" id="more-title">Mais</flux:heading>

        <ul class="-mx-1">
            @foreach ($more as $item)
                <li>
                    <a href="{{ route($item->route) }}" wire:navigate @if ($loop->first) autofocus @endif @if ($nav->isCurrent($item)) aria-current="page" @endif
                       class="flex min-h-12 items-center gap-3 rounded-lg px-3 text-base text-ink hover:bg-canvas focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent-content {{ $nav->isCurrent($item) ? 'bg-accent-soft font-medium text-accent-content' : '' }}">
                        <flux:icon :icon="$item->icon" class="size-5 shrink-0" />
                        {{ $item->label }}
                    </a>
                </li>
            @endforeach
        </ul>

        <form method="POST" action="{{ route('logout') }}" class="border-t border-line pt-3">
            @csrf
            <flux:button type="submit" size="sm" variant="subtle" icon="arrow-right-start-on-rectangle" class="w-full justify-start" data-test="more-logout">Sair</flux:button>
        </form>
    </div>
</flux:modal>
