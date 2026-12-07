// "Ver anteriores" (resources/views/livewire/inbox/messages.blade.php): o Chrome ancora a rolagem do `.vt-talk-list` (flex-col-reverse) e a
// vista pula milhares de px quando as mensagens antigas entram. A ancoragem só se desliga durante a carga: fora dela ela segura a leitura
// quando chega mensagem nova embaixo.

document.addEventListener('alpine:init', () => {
    window.Alpine.data('loadOlder', () => ({
        loading: false,
        stopHold() {},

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

            // O .lead da página antiga chega em outro POST e pode tirar o separador de dia: a bolha sobe e a vista salta. Mede-se a
            // posição da âncora relativa à página (a rolagem do usuário e as páginas novas acima não a mudam) e compensa uma vez.
            this.stopHold();
            const anchor = list?.querySelector('[id^="message-"]');
            const page = anchor?.closest('[wire\\:id]');
            const relBefore = page ? anchor.getBoundingClientRect().top - page.getBoundingClientRect().top : null;

            try {
                await this.$wire.loadOlder();
                this.holdAnchor(list, anchor, page, relBefore);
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

        holdAnchor(list, anchor, page, relBefore) {
            if (relBefore === null) {
                return;
            }

            const observer = new MutationObserver(() => {
                const rel = anchor.isConnected ? anchor.getBoundingClientRect().top - page.getBoundingClientRect().top : relBefore;

                if (!anchor.isConnected || rel !== relBefore) {
                    list.scrollTop += rel - relBefore;
                    this.stopHold();
                }
            });
            const timer = setTimeout(() => this.stopHold(), 5000);

            this.stopHold = () => {
                observer.disconnect();
                clearTimeout(timer);
            };
            observer.observe(list, { childList: true, subtree: true });
        },
    }));
});
