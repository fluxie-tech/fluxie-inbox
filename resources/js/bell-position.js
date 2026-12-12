// Sino: onde fica o painel (`fixed`, `w-96 max-w-[calc(100vw-1rem)]`) para caber na tela quando o botão está na ponta direita (barra superior do celular). Puro, sem DOM (tests/js).

export const PANEL_WIDTH = 384;
export const PANEL_GAP = 8;
const MARGIN = 8;

// `rect`: o botão (left, bottom); devolve o canto superior esquerdo do painel.
export function panelPosition(rect, viewportWidth) {
    const width = Math.min(PANEL_WIDTH, viewportWidth - 2 * MARGIN);

    return {
        x: Math.max(MARGIN, Math.min(rect.left, viewportWidth - width - MARGIN)),
        y: rect.bottom + PANEL_GAP,
    };
}
