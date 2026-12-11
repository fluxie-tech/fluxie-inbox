{{-- Um destino da barra inferior do celular: ícone com rótulo embaixo, alvo de 44 px ou mais. `href` vira link; sem ele, botão (o "Mais"). --}}
@props(['icon', 'label', 'href' => null, 'current' => false, 'badge' => 0, 'name' => null])

<{{ $href ? 'a' : 'button' }}
    @if ($href) href="{{ $href }}" wire:navigate @if ($current) aria-current="page" @endif @else type="button" @endif
    @if ($name) aria-label="{{ $name }}" @endif
    {{ $attributes->class(['flex min-h-11 flex-1 flex-col-reverse items-center justify-end gap-0.5 pb-1.5 pt-1 text-xs font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent-content', $current ? 'text-accent-content' : 'text-ink-2']) }}
>
    {{-- O rótulo vem antes no DOM (e o número do selo depois), na ordem do nome acessível; `flex-col-reverse` o põe embaixo. --}}
    <span>{{ $label }}</span>
    <span @class(['relative flex h-8 w-14 items-center justify-center rounded-full', 'bg-accent-soft' => $current])>
        <flux:icon :icon="$icon" class="size-6" />
        @if ($badge > 0)
            <span aria-hidden="true" class="absolute -top-0.5 end-1 min-w-4 rounded-full bg-danger px-1 text-center text-xs font-semibold tabular-nums leading-4 text-surface">{{ $badge }}</span>
        @endif
    </span>
</{{ $href ? 'a' : 'button' }}>
