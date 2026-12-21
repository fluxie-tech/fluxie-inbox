{{-- Toast que fica na queda (alert-toast.js): fecha só quando a pessoa fecha ou a ocorrência resolve. Visual do toast do Flux (app.css, [data-flux-toast-dialog]). --}}
<div role="status" class="sr-only" data-alert-toast-status wire:ignore></div>
<div x-data="alertToast" popover="manual" data-alert-toast wire:ignore>
    <div x-show="showWhatsapp" x-cloak role="alert" data-flux-toast-dialog data-variant="danger">
        <div class="flex items-start gap-2 p-2">
            <flux:icon.exclamation-triangle variant="mini" class="mt-2 ms-2.5 size-4 shrink-0 text-danger-soft" aria-hidden="true" />
            <p class="min-w-0 flex-1 py-1.5 text-sm font-medium"><span x-text="whatsappText"></span>@unless (auth()->user()?->isAdmin())<span class="block font-normal" data-testid="whatsapp-ask-admin">Avise o administrador: só ele reconecta o número.</span>@endunless</p>
            <div class="flex shrink-0 items-center gap-1">
                @if (auth()->user()?->isAdmin())
                    <flux:button size="sm" variant="ghost" :href="route('configuracoes.canais')" wire:navigate data-flux-toast-action-link>Ver canais</flux:button>
                @endif
                <flux:button type="button" size="sm" variant="ghost" icon="x-mark" aria-label="Fechar" @click="close('whatsapp')" data-alert-toast-close />
            </div>
        </div>
    </div>
    <div x-show="notice !== null" x-cloak data-flux-toast-dialog data-variant="success">
        <div class="flex items-start gap-2 p-2">
            <flux:icon.check-circle variant="mini" class="mt-2 ms-2.5 size-4 shrink-0 text-ok-soft" aria-hidden="true" />
            <p class="min-w-0 flex-1 py-1.5 pe-2 text-sm font-medium" x-text="noticeText"></p>
        </div>
    </div>
    <div x-show="showServer" x-cloak role="alert" data-flux-toast-dialog data-variant="danger">
        <div class="flex items-start gap-2 p-2">
            <flux:icon.exclamation-triangle variant="mini" class="mt-2 ms-2.5 size-4 shrink-0 text-danger-soft" aria-hidden="true" />
            <p class="min-w-0 flex-1 py-1.5 text-sm font-medium">Sem conexão com o servidor</p>
            <flux:button type="button" size="sm" variant="ghost" icon="x-mark" aria-label="Fechar" @click="close('server')" data-alert-toast-close class="shrink-0" />
        </div>
    </div>
</div>
