// Prévia da foto e do PDF recebidos (resources/views/livewire/inbox/media.blade.php): clique abre, Esc/clique fora/X fecham.
// Fica aqui, e não num `x-data` inline, porque o build CSP do Alpine não aceita método dentro do atributo.
import { consumeEscape } from './escape-consumer.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('photoPreview', () => ({
        open: false,

        // Esc na captura da janela: fecha só a prévia aberta, sem fechar junto o painel da conversa.
        escape(event) {
            if (consumeEscape(this.open, event)) {
                this.open = false;
            }
        },
    }));

    // PDF: igual à foto, mas devolve o foco ao botão que abriu. O `iframe` só nasce com a prévia aberta (`x-if` na view).
    window.Alpine.data('pdfPreview', () => ({
        open: false,

        // Foco no X ao abrir: sem isso ele ficaria no "Abrir" atrás do véu e o Esc não chegaria aqui.
        show() {
            this.open = true;
            this.$nextTick(() => this.$refs.closer.focus());
        },

        close() {
            this.open = false;
            this.$refs.opener.focus();
        },

        escape(event) {
            if (consumeEscape(this.open, event)) {
                this.close();
            }
        },
    }));
});
