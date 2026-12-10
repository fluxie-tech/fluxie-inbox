// Modais Transferir e Encerrar (resources/views/livewire/inbox/partials/transfer.blade.php e close.blade.php). O foco preso, o Esc, o clique fora e o foco de volta ao botão
// que abriu são do <dialog> nativo do Flux; aqui ficam só as duas regras nossas (o mesmo `inboxModal` serve aos dois). Fica neste arquivo, e não num `x-data` inline, porque o
// build CSP do Alpine não aceita método dentro do atributo. O `cancel` não borbulha, por isso os ouvintes entram direto no <dialog>.

/** Esc não pode descartar o que a pessoa já escreveu (nota da transferência, resumo do encerramento): aí só o Cancelar fecha. */
const hasTypedText = (values) => values.some((value) => String(value ?? '').trim() !== '');

// Sem `document` (testes em node) o registro não roda.
if (typeof document !== 'undefined') document.addEventListener('alpine:init', () => {
    window.Alpine.data('inboxModal', () => ({
        dialog: null,
        guard: null,
        release: null,
        // Aviso do modal quando o Esc ou o clique fora é barrado; a região viva fica no modal (`role="status"`), então o leitor de tela o anuncia.
        warning: '',

        init() {
            this.dialog = this.$el.closest('dialog');
            // O Flux não dá nome ao diálogo: o título (h2) do modal é o nome acessível.
            this.dialog.setAttribute('aria-labelledby', this.$el.querySelector('h2[id]').id);

            // Esc ou clique fora não descarta o que a pessoa já escreveu (a nota ou o resumo); só o Cancelar e o X fecham.
            this.guard = (event) => {
                const fields = [...this.$el.querySelectorAll('input:not([type=hidden]):not([type=radio]), textarea')].map((field) => field.value);

                if (! hasTypedText(fields)) return;

                event.preventDefault();
                this.warning = 'Há texto digitado. Use Cancelar para descartar.';
            };
            // Fechou por X, Esc ou fora: o servidor ainda tem o painel aberto. Fechado pelo servidor ($panel já nulo), não pede de novo.
            this.release = () => {
                if (this.$wire.panel) this.$wire.closePanel();
            };

            this.dialog.addEventListener('cancel', this.guard);
            this.dialog.addEventListener('close', this.release);
        },

        destroy() {
            this.dialog?.removeAttribute('aria-labelledby');
            this.dialog?.removeEventListener('cancel', this.guard);
            this.dialog?.removeEventListener('close', this.release);
        },
    }));
});
