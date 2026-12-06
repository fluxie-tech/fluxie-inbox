// Posição do menu da mensagem (resources/js/conversation-context-menu.js): abaixo do botão, ou acima se não couber, sempre dentro da área da
// conversa e da tela. `above` diz ao menu de que lado crescer na animação (transform-origin). Puro, para testar sem navegador.

const MARGIN = 8;
const GAP = 4;

/**
 * @param {{ button: {top: number, bottom: number, right: number}, menuWidth: number, menuHeight: number, area: {top: number, bottom: number} | null, viewportWidth: number, viewportHeight: number }} input
 * @returns {{ top: number, left: number, above: boolean }}
 */
export function placeMenu({ button, menuWidth, menuHeight, area, viewportWidth, viewportHeight }, margin = MARGIN, gap = GAP) {
    // O limite é a área da conversa (acima do campo de resposta), não a tela inteira.
    const floor = Math.min(area?.bottom ?? viewportHeight, viewportHeight) - margin;
    const ceiling = Math.max(area?.top ?? 0, 0) + margin;
    const below = button.bottom + gap;
    const wanted = below + menuHeight > floor ? button.top - menuHeight - gap : below;
    const top = Math.max(Math.min(wanted, floor - menuHeight), ceiling);
    // O máximo vem de dentro do mínimo: menu mais largo que a tela fica na margem esquerda.
    const left = Math.max(Math.min(button.right - menuWidth, viewportWidth - menuWidth - margin), margin);

    return { top, left, above: wanted !== below };
}

/**
 * Barra de reações ao lado da carinha: centrada na altura dela, alinhada à direita da carinha na mensagem nossa e à esquerda na do
 * cliente, sempre dentro da tela. `origin` é o lado de onde a animação cresce.
 * @param {{ button: {top: number, bottom: number, left: number, right: number}, barWidth: number, barHeight: number, out: boolean, viewportWidth: number }} input
 * @returns {{ top: number, left: number, origin: string }}
 */
export function placeBar({ button, barWidth, barHeight, out, viewportWidth }, margin = MARGIN) {
    const top = button.top + (button.bottom - button.top - barHeight) / 2;
    const left = Math.min(Math.max(out ? button.right - barWidth : button.left, margin), viewportWidth - barWidth - margin);

    return { top, left, origin: out ? 'right' : 'left' };
}
