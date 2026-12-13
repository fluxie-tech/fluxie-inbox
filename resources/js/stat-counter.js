// Número animado do x-stat. O valor novo chega pelo atributo data-count-to (o morph do Livewire o atualiza); o texto que anima fica num
// filho wire:ignore, para o morph não o desfazer no meio da contagem. O leitor de tela lê o valor final num irmão sr-only.

import { createCounter } from './count-to';
import { durationMedium, reducedMotion } from './motion';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('countTo', () => ({
        counter: null,
        watcher: null,

        init() {
            const live = this.$el.querySelector('[data-count-live]');

            this.counter = createCounter({
                write: (text) => { live.textContent = text; },
                raf: (callback) => requestAnimationFrame(callback),
                cancel: (handle) => cancelAnimationFrame(handle),
                reduced: reducedMotion,
                duration: durationMedium,
            });
            this.counter.set(this.$el.dataset.countTo);
            this.watcher = new MutationObserver(() => this.counter.set(this.$el.dataset.countTo));
            this.watcher.observe(this.$el, { attributes: true, attributeFilter: ['data-count-to'] });
        },

        destroy() {
            this.watcher?.disconnect();
        },
    }));
});
