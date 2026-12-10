// "Fora do SLA" do resumo da Fila (Queue::showOverdue) pede ao navegador que foque o primeiro card, já com a lista redesenhada.

/** O primeiro card que dá para focar: um card dentro do grupo recolhido "Na automação" não tem caixa (`offsetParent` nulo). */
export function firstFocusable(cards) {
    return Array.from(cards).find((card) => card.offsetParent !== null) ?? null;
}

if (typeof window !== 'undefined') {
    window.addEventListener('queue-focus-first', () => {
        // O evento chega junto com o HTML novo: o quadro seguinte já tem a lista redesenhada.
        requestAnimationFrame(() => firstFocusable(document.querySelectorAll('.queue-card'))?.focus());
    });
}
