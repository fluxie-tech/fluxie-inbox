// Dica das barras de Relatórios: abre com o mouse e com o foco, fecha ao sair e com Esc de qualquer lugar da página (a dica aberta só pelo mouse também fecha;
// WCAG 1.4.13). A linha escuta o Esc na `window`, na captura, e só consome a tecla quando a dica estava aberta, para o Esc seguir para outros controles.
// Componente registrado, não expressão em linha: o Alpine do app é a versão CSP e não executa `if` nem objeto em linha.
import { consumeEscape } from './escape-consumer.js';

if (typeof document !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('chartTip', () => ({
            tip: false,

            show() {
                this.tip = true;
            },

            hide() {
                this.tip = false;
            },

            escape(event) {
                if (consumeEscape(this.tip, event)) {
                    this.tip = false;
                }
            },
        }));
    });
}
