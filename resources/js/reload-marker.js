// Marca compartilhada entre asset-version.js e composer-mode.js (módulo à parte: sem efeito colateral ao importar).

let reloading = false;

/** A aba está recarregando por versão nova: o `request.cancel()` da resposta rejeita a chamada Livewire, que não é falha de rede. */
export const isReloadingForVersion = () => reloading;

export const markReloadingForVersion = () => {
    reloading = true;
};
