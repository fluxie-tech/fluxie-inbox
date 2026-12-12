// Modais Transferir, Encerrar e Nova conversa (resources/views/livewire/inbox/partials/transfer.blade.php, close.blade.php e new-conversation.blade.php). O foco preso, o Esc, o clique fora e o foco de volta ao botão
// que abriu são do <dialog> nativo do Flux; aqui ficam só as duas regras nossas (o mesmo `inboxModal` serve aos dois). Fica neste arquivo, e não num `x-data` inline, porque o
// build CSP do Alpine não aceita método dentro do atributo. O `cancel` não borbulha, por isso os ouvintes entram direto no <dialog>.

/** Esc não pode descartar o que a pessoa já escreveu (nota da transferência, resumo do encerramento): aí só o Cancelar fecha. */
const hasTypedText = (values) => values.some((value) => String(value ?? '').trim() !== '');

/** Ficha do contato (`data-changes-only`): os campos já vêm preenchidos, então só o que mudou desde a abertura conta como digitado. */
const hasChanged = (baseline, values) => baseline !== null && values.some((value, index) => String(value ?? '') !== String(baseline[index] ?? ''));

// Sem `document` (testes em node) o registro não roda.
if (typeof document !== 'undefined') document.addEventListener('alpine:init', () => {
    window.Alpine.data('inboxModal', () => ({
        dialog: null,
        guard: null,
        release: null,
        clear: null,
        // Aviso do modal quando o Esc ou o clique fora é barrado; a região viva fica no modal (`role="status"`), então o leitor de tela o anuncia.
        warning: '',

        baseline: null,

        init() {
            this.dialog = this.$el.closest('dialog');
            // Ficha de contato no painel de detalhes da Inbox (`aside`, sem diálogo): não há o que guardar.
            if (this.dialog === null) return;
            // O Flux não dá nome ao diálogo: o título (h2) do modal é o nome acessível.
            this.dialog.setAttribute('aria-labelledby', this.$el.querySelector('h2[id]').id);

            // Esc ou clique fora não descarta o que a pessoa já escreveu (a nota ou o resumo); só o Cancelar e o X fecham.
            const typed = () => [...this.$el.querySelectorAll('input:not([type=hidden]):not([type=radio]), textarea')].map((field) => field.value);

            const changesOnly = this.$el.hasAttribute('data-changes-only');
            // Depois do Alpine e do `wire:model` preencherem os campos.
            if (changesOnly) this.$nextTick(() => { this.baseline = typed(); });
            const dirty = () => changesOnly ? hasChanged(this.baseline, typed()) : hasTypedText(typed());

            this.guard = (event) => {
                if (! dirty()) return;

                event.preventDefault();
                this.warning = 'Há texto digitado. Use Cancelar para descartar.';
            };
            // Apagou o texto depois do aviso: o aviso não tem mais motivo e some.
            this.clear = () => {
                if (this.warning !== '' && ! dirty()) this.warning = '';
            };
            // Fechou por X, Esc ou fora: o servidor ainda tem o painel aberto. Fechado pelo servidor ($panel já nulo), não pede de novo.
            // Só o form marcado (`data-releases-panel`: Transferir, Encerrar) fala com o Inbox; o `$wire` devolve função para nome ausente, então a Nova conversa daria 500.
            this.release = () => {
                this.warning = '';
                if (this.$el.hasAttribute('data-releases-panel') && this.$wire.panel) this.$wire.closePanel();
            };

            this.$el.addEventListener('input', this.clear);
            this.dialog.addEventListener('cancel', this.guard);
            this.dialog.addEventListener('close', this.release);
        },

        destroy() {
            this.$el?.removeEventListener('input', this.clear);
            this.dialog?.removeAttribute('aria-labelledby');
            this.dialog?.removeEventListener('cancel', this.guard);
            this.dialog?.removeEventListener('close', this.release);
        },
    }));
});
