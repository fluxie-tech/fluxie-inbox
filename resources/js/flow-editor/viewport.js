// A Automação só abre no computador (a partir de 1024 px, o `lg` do Tailwind): abaixo disso o editor nem é iniciado.

export const DESKTOP = '(min-width: 1024px)';

/** Chama `start` já, se a tela é larga, ou na primeira vez que ficar (tablet girando). Uma vez iniciado, nunca é desfeito: voltar a ficar estreita só esconde o editor. Devolve o cancelamento da espera (sair da tela, na navegação SPA, antes de ela ficar larga). */
export function startWhenDesktop(query, start) {
    if (query.matches) {
        start();

        return () => {};
    }

    const onChange = (event) => {
        if (event.matches) {
            query.removeEventListener('change', onChange);
            start();
        }
    };

    query.addEventListener('change', onChange);

    return () => query.removeEventListener('change', onChange);
}
