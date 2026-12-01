{{-- Aviso de reinício do sistema: system-update.js o mostra (camada superior via popover, acima de diálogos) quando o Livewire recebe 502/503/504, 404 do proxy ou falha de rede. A região de leitura fica sempre presente e fora do aviso (escondido, ele não anuncia o texto); o script a preenche ao mostrar e deixa o resto da página inerte. --}}
<div data-restart-status role="status" aria-live="polite" class="sr-only"></div>
<div data-restart-overlay hidden popover="manual" class="m-0 size-full max-h-none max-w-none overflow-hidden border-0 bg-transparent p-0">
    <div class="flex size-full items-center justify-center bg-black/40 p-4 backdrop-blur-sm">
        <div class="flex items-center gap-3 rounded-xl border border-line bg-surface px-5 py-4 text-sm text-ink-2 shadow-xl">
            <span class="size-4 shrink-0 animate-spin rounded-full border-2 border-line border-t-ink-2 motion-reduce:animate-none" aria-hidden="true"></span>
            <span data-restart-text>Reiniciando o sistema. A página volta sozinha.</span>
        </div>
    </div>
</div>
