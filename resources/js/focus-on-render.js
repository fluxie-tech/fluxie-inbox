// Elemento que recebe o foco ao aparecer: a ficha do contato chega por wire:model depois que o flyout do Flux já abriu (e já pôs o foco no body).
// Uso: <h2 tabindex="-1" x-data="focusOnRender">. Alpine CSP: só nome de componente, sem expressão.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('focusOnRender', () => ({
        init() {
            // Espera o quadro seguinte: dentro do <dialog> recém-aberto o elemento ainda pode estar sem layout.
            requestAnimationFrame(() => this.$el.focus({ preventScroll: true }));
        },
    }));
});
