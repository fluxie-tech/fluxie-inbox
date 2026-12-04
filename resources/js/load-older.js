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

            try {
                await this.$wire.loadOlder();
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
    }));
});
