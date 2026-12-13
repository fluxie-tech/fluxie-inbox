// Subir/Descer em lista ordenada: o morph do Livewire move a linha no DOM e o foco cai no body. Guarda qual botão foi clicado e, quando a
// lista muda, devolve o foco a ele (ou ao outro botão da mesma linha, se este ficou desabilitado na ponta).
// Uso: <ul x-data="keepRowFocus" x-on:click="remember">, botões com data-move-id e data-move-dir (up|down). Alpine CSP: só nomes.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('keepRowFocus', () => ({
        saved: null,
        init() {
            new MutationObserver(() => this.restore()).observe(this.$el, { childList: true, subtree: true });
        },
        remember(event) {
            const button = event.target.closest('[data-move-id]');
            this.saved = button ? { id: button.dataset.moveId, dir: button.dataset.moveDir } : null;
            // Sem mudança na lista (botão na ponta) o clique não deve deixar o botão guardado para a próxima mutação.
            if (this.saved) setTimeout(() => { this.saved = null; }, 3000);
        },
        restore() {
            if (this.saved === null || document.activeElement !== document.body) return;
            const { id, dir } = this.saved;
            const pick = (d) => this.$el.querySelector('[data-move-id="' + id + '"][data-move-dir="' + d + '"]:not([disabled])');
            const target = pick(dir) ?? pick(dir === 'up' ? 'down' : 'up');
            this.saved = null;
            target?.focus({ preventScroll: true });
        },
    }));
});
