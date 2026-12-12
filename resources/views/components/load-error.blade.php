{{-- Estado de erro de carregamento (load-error.js): no visual do estado vazio, dentro do componente que falhou. --}}
<div data-load-error role="alert" {{ $attributes->class('flex flex-col items-center gap-3 p-8 text-center') }}>
    <span class="flex size-12 items-center justify-center rounded-full bg-danger-soft text-danger">
        <flux:icon name="exclamation-triangle" class="size-6" />
    </span>
    <p class="text-base font-semibold text-ink">Não deu para carregar</p>
    <p class="max-w-xs text-sm text-ink-2">Nada se perdeu. O que você digitou continua aí.</p>
    <flux:button type="button" size="sm" variant="primary" data-load-error-retry>Tentar de novo</flux:button>
</div>
