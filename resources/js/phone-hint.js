// Aviso de formato ao vivo do campo "Ou um telefone novo" (resources/views/livewire/inbox/new-conversation.blade.php).
// Espelha App\Support\PhoneFormat::toWaId (veredito) e ::display (como fica); tests/js/fixtures/phone-samples.json prova a concordância.

function display(digits) {
    const national = digits.startsWith('55') && (digits.length === 13 || digits.length === 12);
    if (!national) return '+' + digits;
    const mid = digits.length === 13 ? 5 : 4;
    return '(' + digits.slice(2, 4) + ') ' + digits.slice(4, 4 + mid) + '-' + digits.slice(4 + mid);
}

/** Devolve { state: empty|incomplete|valid|invalid, text, shown }; `shown` é o número como fica, só quando válido. */
export function phoneHint(input) {
    const raw = String(input ?? '');
    if (raw.trim() === '') return { state: 'empty', text: '', shown: null };

    const international = raw.trim().startsWith('+');
    let digits = raw.replace(/\D/g, '');
    if (!international) digits = digits.replace(/^0+/, '');
    if (!international && (digits.length === 10 || digits.length === 11)) digits = '55' + digits;

    if (digits.length >= 8 && digits.length <= 15) {
        const shown = display(digits);
        return { state: 'valid', text: 'Vai como ' + shown, shown };
    }
    if (digits.length > 15) return { state: 'invalid', text: 'Número longo demais: no máximo 15 dígitos.', shown: null };
    if (digits.length === 0 && !/^[\s+()-]*$/.test(raw)) return { state: 'invalid', text: 'Use só números, com DDD.', shown: null };

    return { state: 'incomplete', text: 'Faltam dígitos: informe o DDD e o número.', shown: null };
}

// Sem `document` (testes em node) o registro não roda.
if (typeof document !== 'undefined') document.addEventListener('alpine:init', () => {
    window.Alpine.data('phoneHint', () => ({
        state: 'empty',
        text: '',
        showError: false,

        init() {
            const { for: inputId, hasError } = this.$el.dataset;
            this.showError = hasError === 'true';
            this.input = document.getElementById(inputId);
            this.listener = () => this.typed();
            this.input.addEventListener('input', this.listener);
            // O Livewire preenche o campo (telefone vindo da paleta) sem disparar `input`.
            this.$nextTick(() => this.refresh());
        },

        // A wire:key nova (erro novo) refaz o componente e o campo continua na página: sem isto o ouvinte antigo ficaria ligado.
        destroy() {
            this.input.removeEventListener('input', this.listener);
        },

        typed() {
            this.showError = false;
            this.refresh();
        },

        refresh() {
            const hint = phoneHint(this.input.value);
            this.text = hint.text;
            this.$el.toggleAttribute('data-error', this.showError);
            this.$el.dataset.state = hint.state;
            // O leitor de tela só ouve quando o estado muda (não a cada tecla); o erro do servidor já se anuncia sozinho (role="alert").
            if (hint.state !== this.state) {
                this.state = hint.state;
                if (!this.showError) this.$refs.status.textContent = hint.text;
            }
        },
    }));
});
