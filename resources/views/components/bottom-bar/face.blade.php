{{-- O miolo de um destino da barra inferior (ver item.blade.php). O rótulo vem antes no DOM (e o número do selo depois), na ordem do nome acessível; `flex-col-reverse` o põe embaixo. --}}
<span>{{ $label }}</span>
<span @class(['relative flex h-8 w-14 items-center justify-center rounded-full', 'bg-accent-soft' => $current])>
    <flux:icon :icon="$icon" class="size-6" />
    @if ($badge > 0)
        <span aria-hidden="true" class="absolute -top-0.5 end-1 min-w-4 rounded-full bg-danger px-1 text-center text-xs font-semibold tabular-nums leading-4 text-surface">{{ $badge }}</span>
    @endif
</span>
