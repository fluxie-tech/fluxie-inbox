// O Voltar do navegador num wire:navigate restaura o HTML guardado ao sair da página. No editor da Automação isso reabre o grafo
// de antes do Salvar (um novo Salvar desfaria o que foi salvo); na lista, o status e a versão publicada ficam velhos.
// Para essas telas o Voltar recarrega do servidor (o Livewire já tinha trocado a URL pelo popstate; só a cópia é descartada).

const FRESH = /^\/automacao(\/\d+)?\/?$/;

export function restoreFresh(event, reload) {
    const { url, history, cached } = event.detail ?? {};

    if (history && cached && FRESH.test(new URL(url).pathname)) {
        event.preventDefault();
        reload();
    }
}

if (typeof document !== 'undefined') {
    document.addEventListener('livewire:navigate', (event) => restoreFresh(event, () => window.location.reload()));
}
