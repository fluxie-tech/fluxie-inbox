// Clicar no bloco citado rola até a mensagem original e a destaca por um instante. Sem fazer nada quando a original não
// está na página (o transcript é paginado): nesse caso o bloco só mostra o trecho guardado.

document.addEventListener('click', (event) => {
    const quote = event.target.closest('[data-quote-target]');
    const original = quote?.dataset.quoteTarget ? document.getElementById(`message-${quote.dataset.quoteTarget}`) : null;

    if (!original) {
        return;
    }

    const still = globalThis.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true;
    original.scrollIntoView({ block: 'center', behavior: still ? 'auto' : 'smooth' });
    // Só o que a bolha ainda não tem entra e sai: o `rounded-xl` que ela já trazia não pode sumir no fim do destaque.
    const added = ['rounded-xl', 'ring-2', 'ring-accent'].filter((name) => !original.classList.contains(name));
    original.classList.add(...added);
    setTimeout(() => original.classList.remove(...added), 1500);
});
