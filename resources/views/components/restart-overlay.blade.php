{{-- Aviso de reinício do sistema: system-update.js o mostra quando o Livewire recebe 502/503/504, 404 do proxy ou falha de rede. --}}
<div data-restart-overlay hidden role="status" aria-live="polite">
    <div class="fixed inset-0 z-[100] flex items-center justify-center bg-black/40 p-4 backdrop-blur-sm">
        <div class="flex items-center gap-3 rounded-xl border border-line bg-surface px-5 py-4 text-sm text-ink-2 shadow-xl">
            <span class="size-4 shrink-0 animate-spin rounded-full border-2 border-line border-t-ink-2" aria-hidden="true"></span>
            Reiniciando o sistema. A página volta sozinha.
        </div>
    </div>
</div>
