// Dica das barras de Relatórios: abre com o mouse e com o foco, fecha ao sair e com Esc de qualquer lugar da página (a dica aberta só pelo mouse também fecha;
// WCAG 1.4.13). A linha escuta o Esc na `window`, na captura, e só consome a tecla quando a dica estava aberta, para o Esc seguir para outros controles.
// Componente registrado, não expressão em linha: o Alpine do app é a versão CSP e não executa `if` nem objeto em linha.
import { consumeEscape } from './escape-consumer.js';

// O texto da célula do mapa de calor tocada; fora de uma célula (o espaço entre elas, os rótulos), nada.
export const cellLabel = (target) => target?.closest?.('[data-testid="heatmap-cell"]')?.getAttribute('title') ?? '';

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

        // Mapa de calor: o toque (ou clique) numa célula escreve o valor dela ("ter 14h: 12 mensagens", o `title` da célula) embaixo do mapa.
        window.Alpine.data('heatmapTap', () => ({
            picked: '',

            pick(event) {
                this.picked = cellLabel(event.target);
            },
        }));
    });
}
