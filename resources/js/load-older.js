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
            // âncora relativa ao 1º elemento com caixa da página de cima (a rolagem do usuário move os dois juntos) e compensa uma vez.
            this.stopHold();
            const anchor = list?.querySelector('[id^="message-"]');
            const page = anchor?.closest('[wire\\:id]');

            try {
                await this.$wire.loadOlder();
                this.holdAnchor(list, anchor, page);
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

        holdAnchor(list, anchor, page) {
            // A raiz da página é `display: contents` (sem caixa): a referência é um descendente da página acima, que só existe após o POST 1.
            let above = page?.previousElementSibling;

            while (above && !above.matches('[wire\\:id]')) {
                above = above.previousElementSibling;
            }

            const ref = above && [...above.querySelectorAll('*')].find((el) => el.getClientRects().length > 0);

            if (!ref) {
                return;
            }

            const rel = () => anchor.getBoundingClientRect().top - ref.getBoundingClientRect().top;
            const relBefore = rel();
            const observer = new MutationObserver(() => {
                if (anchor.isConnected && ref.isConnected) {
                    const delta = rel() - relBefore;

                    if (delta) {
                        list.scrollTop += delta;
                    } else {
                        return;
                    }
                }

                this.stopHold();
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
