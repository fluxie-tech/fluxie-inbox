// Subir/Descer em lista ordenada: o morph do Livewire move a linha no DOM e o foco cai no body. Guarda qual botão foi clicado e, quando a
// lista muda, devolve o foco a ele (ou ao outro botão da mesma linha, se este ficou desabilitado na ponta).
// A troca das linhas desliza por FLIP no cliente: mede as linhas logo antes do morph (hook 'morph'), deixa o morph reordenar e anima do lugar antigo (inverso) até o
// novo. É WAAPI, sem bloquear clique: a linha segue clicável e uma resposta no meio da animação parte da posição em que a linha está (retarget).
// Uso: <ul x-data="keepRowFocus" x-on:click="remember">, botões com data-move-id e data-move-dir (up|down). Alpine CSP: só nomes.
import { fastMotion, reducedMotion } from './motion.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('keepRowFocus', () => ({
        saved: null,
        // Um move por vez: o Livewire junta ações iguais na fila e engoliria o segundo Enter de uma rajada; encadeadas, cada uma vira sua requisição.
        chain: Promise.resolve(),
        // Moves na fila serial (esperando ou em voo): o botão guardado só se apaga quando a fila esvazia.
        queued: 0,
        // Topo de cada linha (visual, com a animação em curso) logo antes do morph de um move; vira nulo ao animar.
        first: null,
        running: [],
        offs: [],
        init() {
            new MutationObserver(() => { this.flip(); this.restore(); }).observe(this.$el, { childList: true, subtree: true });
            // O botão guardado vive até a resposta da requisição que o levou: um clique novo (rajada de Enter, requisição na fila) troca o
            // guardado, e a resposta anterior não o apaga.
            const hook = () => {
                this.offs.push(window.Livewire.hook('commit', ({ respond }) => {
                    const sent = this.saved;
                    respond(() => this.settle(sent));
                }));
                this.offs.push(window.Livewire.hook('morph', ({ el }) => this.measure(el)));
            };
            window.Livewire ? hook() : document.addEventListener('livewire:init', hook, { once: true });
        },
        destroy() {
            this.offs.forEach((off) => off());
        },
        settle(sent) {
            // Depois do morph (e do restore) desta resposta.
            setTimeout(() => { this.first = null; if (this.saved === sent && this.queued === 0) this.saved = null; }, 0);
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
        rows() {
            return [...this.$el.querySelectorAll(':scope > li')];
        },
        // Só morph de move (botão clicado) deste componente e sem reduced-motion: editar, criar e apagar não animam.
        measure(component) {
            this.first = this.saved === null || ! component.contains(this.$el) || reducedMotion() ? null : new Map(this.rows().map((row) => [row, row.getBoundingClientRect().top]));
        },
        flip() {
            const first = this.first;
            this.first = null;
            if (first === null) return;
            // Animação em curso sai antes de medir o lugar novo; o "primeiro" já foi medido com ela aplicada.
            this.running.forEach((animation) => animation.cancel());
            const { duration, easing } = fastMotion();
            this.running = this.rows().flatMap((row) => {
                const delta = (first.get(row) ?? row.getBoundingClientRect().top) - row.getBoundingClientRect().top;

                return Math.abs(delta) < 1 ? [] : [row.animate([{ transform: 'translateY(' + delta + 'px)' }, { transform: 'translateY(0)' }], { duration, easing })];
            });
        },
        restore() {
            // O mousedown no meio da animação pode largar o foco no <main id="conteudo"> (tabindex -1), não só no body.
            const lost = document.activeElement === document.body || document.activeElement?.id === 'conteudo';
            if (this.saved === null || ! lost) return;
            const { id, dir } = this.saved;
            const pick = (d) => this.$el.querySelector('[data-move-id="' + id + '"][data-move-dir="' + d + '"]:not([disabled])');
            const target = pick(dir) ?? pick(dir === 'up' ? 'down' : 'up');
            target?.focus({ preventScroll: true });
        },
    }));
});
