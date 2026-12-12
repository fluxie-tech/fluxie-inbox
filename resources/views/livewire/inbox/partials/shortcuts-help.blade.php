{{-- A lista dos atalhos (resources/js/queue-keys.js, tecla "?"): o <dialog> nativo cuida do Esc e do foco de volta; a Fila não reage às teclas enquanto ele está aberto. `wire:ignore`: sem isso o morph do Inbox (evento em tempo real) tira o `open` e a lista some no meio da leitura. --}}
<dialog wire:ignore id="queue-keys-help" aria-labelledby="queue-keys-help-title" class="m-auto w-[calc(100vw-2rem)] max-w-[28rem] overflow-hidden rounded-xl border border-line bg-surface p-0 text-ink shadow-xl backdrop:bg-black/40">
    <form method="dialog" class="flex flex-col gap-4 p-5">
        <h2 id="queue-keys-help-title" class="text-base font-semibold">Atalhos de teclado</h2>
        <dl class="grid grid-cols-[auto_1fr] items-center gap-x-4 gap-y-2 text-sm">
            @foreach ([['J', 'Próxima conversa'], ['K', 'Conversa anterior'], ['E', 'Encerrar'], ['A', 'Assumir'], ['R', 'Responder'], ['?', 'Esta lista'], ['Ctrl K', 'Buscar']] as [$key, $label])
                <dt><kbd class="rounded border border-line bg-surface-2 px-1.5 py-0.5 text-xs font-medium text-ink" @if ($key === 'Ctrl K') data-palette-hint @endif>{{ $key }}</kbd></dt>
                <dd class="text-ink-2">{{ $label }}</dd>
            @endforeach
        </dl>
        <div class="flex justify-end">
            <flux:button type="submit" size="sm">Fechar</flux:button>
        </div>
    </form>
</dialog>
