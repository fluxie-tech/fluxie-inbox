// Toast no celular: nome acessível do X (o Flux não dá um) e altura real do rodapé da conversa, para o toast subir acima do compositor (var --conversation-footer-h, usada em app.css).

// O texto do X é fixo no componente do Flux; aqui ele ganha "Fechar" sem copiar o componente.
export function labelCloseButtons(group) {
    group.querySelectorAll('ui-close button').forEach((b) => {
        if (! b.hasAttribute('aria-label')) b.setAttribute('aria-label', 'Fechar');
    });
}

if (typeof document !== 'undefined') {
    let observed = null;
    const root = document.documentElement;
    const resizer = new ResizeObserver(([entry]) => {
        root.style.setProperty('--conversation-footer-h', `${entry.target.offsetHeight}px`);
    });

    // O rodapé some e volta com o morph do Livewire: a cada toast confere qual é o atual.
    const trackFooter = () => {
        const footer = document.querySelector('[data-conversation-footer]');

        if (footer !== observed) {
            if (observed) resizer.unobserve(observed);
            observed = footer;
            if (footer) resizer.observe(footer);
        }
    };

    document.addEventListener('toast-show', () => {
        trackFooter();

        // O Flux monta o toast depois do evento.
        requestAnimationFrame(() => document.querySelectorAll('ui-toast-group').forEach(labelCloseButtons));
    });
    // O toast que fica (alert-toast.js) também sobe acima do compositor.
    document.addEventListener('alert-toast-show', trackFooter);
}
