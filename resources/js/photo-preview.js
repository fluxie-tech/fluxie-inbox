// Prévia da foto e do PDF recebidos (resources/views/livewire/inbox/media.blade.php): clique abre, Esc/clique fora/X fecham.
// Fica aqui, e não num `x-data` inline, porque o build CSP do Alpine não aceita método dentro do atributo.
import { consumeEscape } from './escape-consumer.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('photoPreview', () => ({
        open: false,

        // Foco no X ao abrir e de volta à foto ao fechar: sem isso o foco ficaria atrás do véu e o Esc não chegaria aqui.
        show() {
            this.open = true;
            this.$nextTick(() => this.$refs.closer.focus());
        },

        // Depois que o x-trap solta: antes disso ele puxaria o foco de volta ao X, que some, e o foco cairia no body.
        close() {
            this.open = false;
            this.$nextTick(() => this.$refs.opener.focus());
        },

        // Esc na captura da janela: fecha só a prévia aberta, sem fechar junto o painel da conversa.
        escape(event) {
            if (consumeEscape(this.open, event)) {
                this.close();
            }
        },
    }));

    // PDF: a mesma janela da foto. O `iframe` só nasce com a prévia aberta (`x-if` na view).
    window.Alpine.data('pdfPreview', () => ({
        open: false,

        // Foco no X ao abrir: sem isso ele ficaria no "Abrir" atrás do véu e o Esc não chegaria aqui.
        show() {
            this.open = true;
            this.$nextTick(() => this.$refs.closer.focus());
        },

        // Depois que o x-trap solta: antes disso ele puxaria o foco de volta ao X, que some, e o foco cairia no body.
        close() {
            this.open = false;
            this.$nextTick(() => this.$refs.opener.focus());
        },

        escape(event) {
            if (consumeEscape(this.open, event)) {
                this.close();
            }
        },
    }));
});
