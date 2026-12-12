// O "(N)" do título da aba: o servidor o escreve no <title> (partials/head) e o menu o avisa quando muda (evento `queue-unread`).
// Ao navegar com wire:navigate o <title> novo já vem do servidor com o número dele.

const PREFIX = /^\(\d+\+?\) /;
const MAX = 99;

/** Troca o "(N) " do começo do título: some com zero, vira "99+" acima de 99. */
export function formatTitle(title, count) {
    const base = title.replace(PREFIX, '');

    return count > 0 ? `(${count > MAX ? `${MAX}+` : count}) ${base}` : base;
}

if (typeof window !== 'undefined') {
    window.addEventListener('queue-unread', (event) => {
        document.title = formatTitle(document.title, Number(event.detail?.count) || 0);
    });
}
