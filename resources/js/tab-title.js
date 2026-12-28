// O "(N)" do título da aba: o servidor o escreve no <title> (partials/head) e o menu o avisa quando muda (evento `queue-unread`).
// Ao navegar com wire:navigate o <title> novo já vem do servidor com o número dele.

const PREFIX = /^\(\d+\+?\) /;
const MAX = 99;

/** Troca o "(N) " do começo do título: some com zero, vira "99+" acima de 99. */
export function formatTitle(title, count) {
    const base = title.replace(PREFIX, '');

    return count > 0 ? `(${count > MAX ? `${MAX}+` : count}) ${base}` : base;
}

/** As respostas podem chegar fora de ordem: vale a contagem lida por último no servidor (`at`), não a que chegou por último. */
export function createReadOrder() {
    let last = 0;

    return (at) => {
        if (at < last) return false;
        last = at;

        return true;
    };
}

if (typeof window !== 'undefined') {
    const isLatest = createReadOrder();

    window.addEventListener('queue-unread', (event) => {
        if (isLatest(Number(event.detail?.at) || 0)) document.title = formatTitle(document.title, Number(event.detail?.count) || 0);
    });
}
