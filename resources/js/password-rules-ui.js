// Lista de requisitos da senha ao vivo (resources/views/components/password-rules.blade.php). A conta é de password-rules.js; aqui só liga ao campo.
import { metRequirements } from './password-rules.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('passwordRules', () => ({
        met: [],
        total: 0,
        showError: false,

        init() {
            const { for: inputId, rules, hasError } = this.$el.dataset;
            this.rules = JSON.parse(rules);
            this.total = Object.keys(this.rules).length;
            this.showError = hasError === 'true';
            this.input = document.getElementById(inputId);
            this.count = 0; // o servidor desenha "0 de N"
            this.refresh();
            this.listener = () => this.typed();
            this.input.addEventListener('input', this.listener);
        },

        // A wire:key nova (erro novo) refaz o componente e o campo continua na página: sem isto o ouvinte antigo ficaria ligado.
        destroy() {
            this.input.removeEventListener('input', this.listener);
        },

        read() {
            return metRequirements(this.input.value, this.rules);
        },

        typed() {
            this.showError = false;
            this.refresh();
        },

        refresh() {
            this.met = this.read();
            this.$el.toggleAttribute('data-error', this.showError);
            // O leitor de tela só ouve quando o número muda (não a cada tecla); trocar o texto por outro igual já dispararia.
            if (this.met.length !== this.count) {
                this.count = this.met.length;
                this.$refs.status.textContent = this.met.length + ' de ' + this.total + (this.total === 1 ? ' requisito atendido' : ' requisitos atendidos');
            }
        },

        isMet(key) {
            return this.met.includes(key) || null;
        },
    }));
});
