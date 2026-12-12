// "Nova conversa" carrega depois da página (`defer`): o pedido de abrir feito antes da carga seria perdido, pois o ouvinte
// `#[On('start-conversation')]` só nasce com o componente. Enquanto o placeholder (`data-new-conversation-pending`) está na
// página o pedido é guardado e, quando a janela chega, reexecutado uma vez (resources/views/livewire/inbox/new-conversation.blade.php).

let request = null;

/** Guarda o pedido (o `detail` do evento) só enquanto a janela ainda não carregou; o último vence. */
export function remember(waiting, detail) {
    if (waiting) {
        request = { contactId: detail?.contactId ?? null, phone: detail?.phone ?? null };
    }
}

/** Entrega o pedido guardado uma única vez. */
export function take() {
    const taken = request;

    request = null;

    return taken;
}

if (typeof document !== 'undefined') {
    document.addEventListener('start-conversation', (event) => {
        remember(document.querySelector('[data-new-conversation-pending]') !== null, event.detail);
    });

    // A página seguinte não herda um pedido da anterior.
    document.addEventListener('livewire:navigate', () => take());

    document.addEventListener('alpine:init', () => {
        window.Alpine.data('newConversationReplay', ($wire) => ({
            init() {
                const pending = take();

                if (pending) {
                    $wire.open(pending.contactId, pending.phone ?? '');
                }
            },
        }));
    });
}
