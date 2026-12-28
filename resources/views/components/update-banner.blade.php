{{-- Faixa da atualização do sistema em todas as telas logadas (system-update.js). O estado inicial vem do servidor, para quem abre a tela no meio; depois segue o evento `system.update`. Flutua abaixo do cabeçalho da conversa e dos filtros da Fila, que ficam à vista: não empurra o layout nem recebe clique. O leitor de tela ouve só a troca de estado, não cada segundo. --}}
@php $notice = app(\App\Services\Update\UpdateNotice::class)->current(); @endphp
<div x-data="updateBanner" data-update-banner data-state="{{ $notice['state'] }}" data-seconds="{{ $notice['seconds'] }}" class="pointer-events-none fixed inset-x-0 top-48 z-40 flex justify-center px-4 sm:top-40">
    <p x-cloak x-show="visible" aria-hidden="true" class="flex items-center gap-2 rounded-xl border border-warn-line bg-surface px-3 py-1.5 text-xs text-ink sm:px-4 sm:py-2 sm:text-sm tabular-nums shadow-md">
        <flux:icon.arrow-path variant="micro" class="size-4 shrink-0 text-warn" />
        <span x-text="text"></span>
    </p>
    <span role="status" class="sr-only" x-text="announcement"></span>
</div>
