// "Fora do SLA" do resumo da Fila (Queue::showOverdue) pede ao navegador que foque o primeiro card, já com a lista redesenhada.

/** Os cards que têm caixa na tela: um card escondido (`offsetParent` nulo) não recebe foco nem entra na navegação por teclado. */
export function visibleCards(cards) {
    return Array.from(cards).filter((card) => card.offsetParent !== null);
}

/** O primeiro card que dá para focar. */
export function firstFocusable(cards) {
    return visibleCards(cards)[0] ?? null;
}

if (typeof window !== 'undefined') {
    window.addEventListener('queue-focus-first', () => {
        // O evento chega junto com o HTML novo: o quadro seguinte já tem a lista redesenhada.
        requestAnimationFrame(() => firstFocusable(document.querySelectorAll('.queue-card'))?.focus());
    });
}
