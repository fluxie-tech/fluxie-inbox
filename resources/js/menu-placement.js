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

/**
 * Botões flutuantes que seguem o mouse sobre uma bolha: o menu no canto de cima, do lado do fim, por dentro dela (32 px com degradê,
 * 24 px redondo sobre mídia), e a reação ao lado, centrada na altura, do lado de dentro da conversa. São `fixed`, sem o corte do
 * `overflow` da área rolável: `visible` diz se o flutuante cabe nela.
 * @param {{ bubble: {top: number, bottom: number, left: number, right: number}, out: boolean, round: boolean, area: {top: number, bottom: number} | null, viewportWidth: number }} input
 * @returns {{ menu: { top: number, left: number, visible: boolean }, react: { top: number, left: number, visible: boolean } }}
 */
export function placeFloaters({ bubble, out, round, area, viewportWidth }, size = 24, inset = 4, gap = GAP, margin = MARGIN) {
    const fits = (top) => area === null || (top >= area.top && top + size <= area.bottom);
    const menuTop = bubble.top + inset;
    const reactTop = bubble.top + (bubble.bottom - bubble.top - size) / 2;
    const reactLeft = out ? bubble.left - gap - size : bubble.right + gap;

    return {
        menu: { top: menuTop, left: bubble.right - inset - (round ? 24 : 32), visible: fits(menuTop) },
        react: { top: reactTop, left: Math.min(Math.max(reactLeft, margin), viewportWidth - size - margin), visible: fits(reactTop) },
    };
}
