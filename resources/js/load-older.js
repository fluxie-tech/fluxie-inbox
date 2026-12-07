// "Ver anteriores" (resources/views/livewire/inbox/messages.blade.php): o Chrome ancora a rolagem do `.vt-talk-list` (flex-col-reverse) e a
// vista pula milhares de px quando as mensagens antigas entram. A ancoragem só se desliga durante a carga: fora dela ela segura a leitura
// quando chega mensagem nova embaixo.

document.addEventListener('alpine:init', () => {
    window.Alpine.data('loadOlder', () => ({
        loading: false,

        async run() {
            // Segundo clique antes da resposta: guardaria o 'none' do primeiro como valor a restaurar.
            if (this.loading) {
                return;
            }

            this.loading = true;
            const list = this.$root.closest('.vt-talk-list');
            const previous = list?.style.overflowAnchor ?? '';

            if (list) {
                list.style.overflowAnchor = 'none';
            }

            // O .lead da página antiga chega em outro POST e pode tirar o separador de dia: a bolha sobe e a vista salta. Compensa uma vez.
            const anchor = list?.querySelector('[id^="message-"]');
            const topBefore = anchor?.getBoundingClientRect().top;

            try {
                await this.$wire.loadOlder();
                this.holdAnchor(list, anchor, topBefore);
            } finally {
                // Um quadro depois do morph da resposta; antes disso o Chrome reancoraria e pularia a vista.
                requestAnimationFrame(() => {
                    this.loading = false;

                    if (list) {
                        list.style.overflowAnchor = previous;
                    }
                });
            }
        },

        holdAnchor(list, anchor, topBefore) {
            if (!anchor) {
                return;
            }

            let timer;
            const observer = new MutationObserver(() => {
                const delta = anchor.isConnected ? anchor.getBoundingClientRect().top - topBefore : 0;

                if (!anchor.isConnected || delta !== 0) {
                    list.scrollTop += delta;
                    stop();
                }
            });
            const stop = () => {
                observer.disconnect();
                clearTimeout(timer);
            };

            observer.observe(list, { childList: true, subtree: true });
            timer = setTimeout(stop, 2000);
        },
    }));
});
