// Painel Encerrar do cabeçalho da conversa (resources/views/livewire/inbox/partials/close.blade.php; vira modal na Tarefa 19 e este arquivo sai).
// O Transferir já é modal (resources/js/inbox-modal.js). Esc e Cancelar fecham o painel e devolvem o foco ao botão que o abriu (sem isso o foco cai no <body> e o leitor de tela perde o lugar).
// Fica aqui, e não num `x-data` inline, porque o build CSP do Alpine não aceita método dentro do atributo.

/** Esc não pode descartar o que a pessoa já escreveu (nota da transferência, resumo do encerramento): aí só o Cancelar fecha. */
export function hasTypedText(values) {
    return values.some((value) => String(value ?? '').trim() !== '');
}

// Sem `document` (testes em node) só a função `hasTypedText` interessa.
if (typeof document !== 'undefined') document.addEventListener('alpine:init', () => {
    window.Alpine.data('inboxPanel', () => ({
        opener: null,

        init() {
            // Ao abrir, o foco ainda está no botão clicado (ou no gatilho do ⋯, para onde o Flux o devolve ao fechar o menu): guarda
            // para devolver no fim e leva o foco ao primeiro campo, para quem usa teclado não passar pelo resto do cabeçalho.
            this.opener = document.activeElement;
            this.$nextTick(() => this.$el.querySelector('select, input:not([type=hidden]), textarea')?.focus());
        },

        close() {
            const opener = this.opener;

            this.$wire.closePanel().then(() => {
                if (opener?.isConnected) {
                    opener.focus({ preventScroll: true });
                }
            });
        },

        escape(event) {
            const fields = [...this.$el.querySelectorAll('input:not([type=hidden]), textarea')].map((field) => field.value);

            if (event.defaultPrevented || hasTypedText(fields)) {
                return;
            }

            this.close();
        },
    }));
});
