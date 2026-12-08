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
            const kept = list?.scrollTop;

            if (list) {
                list.style.overflowAnchor = 'none';
            }

            try {
                await this.$wire.loadOlder();

                // O rAF abaixo roda antes do primeiro layout pós-morph, então o Chrome reancoraria e pularia a vista. Gravar o
                // scrollTop força esse layout agora, ainda com `none`, e repõe a leitura onde estava. Isto só cobre o primeiro layout:
                // os seguintes (onda do áudio) são cobertos pela classe [overflow-anchor:none] no bloco do botão (transcript.blade.php),
                // que o tira da ancoragem; as duas peças andam juntas.
                // shortcut: rolar ou chegar mensagem durante a requisição puxa a vista de volta ao ponto guardado; aceitar até haver queixa.
                if (list) {
                    list.scrollTop = kept;
                }
            } finally {
                // Religa só no quadro seguinte, com o layout do morph já feito sob `none`.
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
