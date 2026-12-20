// Contas do botão direito na conversa (resources/js/conversation-context-menu.js), sem tocar no DOM para testar em node.

/** Retângulo de tamanho zero no ponto do clique, para `placeMenu`: com a direita à largura do menu, ele abre à direita do ponto. */
export function pointRect(x, y, menuWidth) {
    return { top: y, bottom: y, right: x + menuWidth };
}

/** O ponto cai dentro de algum dos retângulos (os `getClientRects()` de uma seleção, um por linha). */
export function pointInRects(rects, x, y) {
    return Array.from(rects).some((r) => x >= r.left && x <= r.right && y >= r.top && y <= r.bottom);
}

/** Copia pela API da área de transferência; sem ela ou sem permissão, cai no modo antigo (`legacy`) sem lançar erro. */
export async function copyText(text, { clipboard, legacy }) {
    try {
        await clipboard.writeText(text);
    } catch {
        legacy();
    }
}

// Deslizar a bolha para responder (toque): o gesto vira horizontal quando anda 10 px mais de lado que para cima, e responde a partir de 64 px.
export const SWIPE_REPLY_PX = 64;

export function swipeAxis(dx, dy) {
    if (Math.hypot(dx, dy) < 10) {
        return null;
    }

    return dx > 0 && Math.abs(dx) > Math.abs(dy) * 1.5 ? 'x' : 'y';
}

/** O que a bolha diz ao menu único (`data-*` da tag com `data-message-menu`). Atributo sem valor chega como '': flag é "existe", nunca truthiness. */
export function messageTarget(dataset) {
    const has = (name) => dataset[name] !== undefined;

    return {
        id: has('messageMenu') ? Number(dataset.messageMenu) : null,
        react: has('react'),
        hasText: has('body'),
        body: dataset.body ?? '',
        note: has('note'),
        edit: has('edit'),
        revoke: has('revoke'),
        out: has('out'),
        sent: dataset.sent ?? '',
        delivered: dataset.delivered ?? '',
        read: dataset.read ?? '',
    };
}
