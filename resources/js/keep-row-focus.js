// Subir/Descer em lista ordenada: o morph do Livewire move a linha no DOM e o foco cai no body. Guarda qual botão foi clicado e, quando a
// lista muda, devolve o foco a ele (ou ao outro botão da mesma linha, se este ficou desabilitado na ponta).
// Uso: <ul x-data="keepRowFocus" x-on:click="remember">, botões com data-move-id e data-move-dir (up|down). Alpine CSP: só nomes.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('keepRowFocus', () => ({
        saved: null,
        // Um move por vez: o Livewire junta ações iguais na fila e engoliria o segundo Enter de uma rajada; encadeadas, cada uma vira sua requisição.
        chain: Promise.resolve(),
        // Moves na fila serial (esperando ou em voo): o botão guardado só se apaga quando a fila esvazia.
        queued: 0,
        init() {
            new MutationObserver(() => this.restore()).observe(this.$el, { childList: true, subtree: true });
            // O botão guardado vive até a resposta da requisição que o levou: um clique novo (rajada de Enter, requisição na fila) troca o
            // guardado, e a resposta anterior não o apaga.
            const hook = () => window.Livewire.hook('commit', ({ respond }) => {
                const sent = this.saved;
                respond(() => this.settle(sent));
            });
            window.Livewire ? hook() : document.addEventListener('livewire:init', hook, { once: true });
        },
        settle(sent) {
            // Depois do morph (e do restore) desta resposta.
            setTimeout(() => { if (this.saved === sent && this.queued === 0) this.saved = null; }, 0);
        },
        // Não é wire:click: o Livewire avalia os argumentos do wire:click sem o escopo do Alpine ao ligar a tela (erro no console).
        move(id, dir) {
            this.queued++;
            this.chain = this.chain.then(() => this.$wire.move(id, dir)).catch(() => {}).finally(() => { this.queued--; });
        },
        remember(event) {
            const button = event.target.closest('[data-move-id]');
            this.saved = button ? { id: button.dataset.moveId, dir: button.dataset.moveDir } : null;
        },
        restore() {
            if (this.saved === null || document.activeElement !== document.body) return;
            const { id, dir } = this.saved;
            const pick = (d) => this.$el.querySelector('[data-move-id="' + id + '"][data-move-dir="' + d + '"]:not([disabled])');
            const target = pick(dir) ?? pick(dir === 'up' ? 'down' : 'up');
            target?.focus({ preventScroll: true });
        },
    }));
});
