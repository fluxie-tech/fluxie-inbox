// "Ver" do aviso de atrasadas da Fila (Queue::showOverdue) pede ao navegador que foque o card de `ticketId`, já com a lista redesenhada.
// Se ele saiu da lista nesse meio-tempo, o foco vai ao primeiro card.

/** Os cards que têm caixa na tela: um card escondido (`offsetParent` nulo) não recebe foco nem entra na navegação por teclado. */
export function visibleCards(cards) {
    return Array.from(cards).filter((card) => card.offsetParent !== null);
}

/** O primeiro card que dá para focar. */
export function firstFocusable(cards) {
    return visibleCards(cards)[0] ?? null;
}

if (typeof window !== 'undefined') {
    window.addEventListener('queue-focus-first', (event) => {
        // O evento chega junto com o HTML novo: o quadro seguinte já tem a lista redesenhada.
        requestAnimationFrame(() => firstFocusable([
            ...document.querySelectorAll(`[wire\\:key="ticket-${event.detail.ticketId}"]`),
            ...document.querySelectorAll('.queue-card'),
        ])?.focus());
    });
}
