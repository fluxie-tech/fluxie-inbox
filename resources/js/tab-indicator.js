// Pílula que desliza sob o item marcado de um flux:radio.group segmented (Fila; Relatórios e Densidade reaproveitam).
// O elemento [data-tab-indicator] vem do Blade (aria-hidden, wire:ignore: o morph do Livewire não o toca) e nasce `hidden`: sem JS, ou com o item
// sem largura (aba oculta), a pílula do Flux continua valendo. O CSS só apaga a do Flux quando este elemento deixa de estar `hidden`.
// O movimento é só transform (translateX + scaleX sobre a largura de antes); no fim a largura exata entra sem transição, para o visual parado ser o de sempre.
// Quem manda é o atributo data-checked do Flux (mouse, toque, setas e a aba que o servidor devolve): um MutationObserver o lê, em vez de ouvir `change`.

document.addEventListener('alpine:init', () => {
    window.Alpine.data('tabIndicator', () => ({
        pill: null,
        index: -1,
        box: null,
        watcher: null,
        sizer: null,

        init() {
            this.pill = this.$el.querySelector('[data-tab-indicator]');

            if (! this.pill) {
                return;
            }

            this.pill.addEventListener('transitionend', (event) => this.settle(event));
            this.watcher = new MutationObserver(() => this.sync());
            this.watcher.observe(this.$el, { attributes: true, attributeFilter: ['data-checked'], childList: true, subtree: true });
            this.sizer = new ResizeObserver(() => this.sync());
            this.sizer.observe(this.$el);
            this.$el.querySelectorAll('[data-flux-radio-segmented]').forEach((item) => this.sizer.observe(item));
            this.sync();
        },

        destroy() {
            this.watcher?.disconnect();
            this.sizer?.disconnect();
        },

        /** Lê o item marcado: outro item desliza; o mesmo item com outra geometria (redimensionou, chegou contador) só se ajusta. */
        sync() {
            const items = [...this.$el.querySelectorAll('[data-flux-radio-segmented]')];
            const item = items.find((candidate) => candidate.hasAttribute('data-checked'));

            // Durante o morph o Flux pode ficar um instante sem item marcado: espera o próximo aviso.
            if (! item) {
                return;
            }

            if (! item.offsetWidth) {
                this.pill.hidden = true;
                this.box = null;

                return;
            }

            // Medida fracionária (getBoundingClientRect) para a pílula cair exatamente sobre o item, sem o arredondamento de offsetLeft/offsetWidth.
            const track = this.$el.getBoundingClientRect();
            const rect = item.getBoundingClientRect();
            const box = { x: rect.left - track.left - this.$el.clientLeft, w: rect.width, y: rect.top - track.top - this.$el.clientTop, h: rect.height };
            const index = items.indexOf(item);
            const moved = ! this.pill.hidden && this.index !== index;

            this.index = index;

            if (this.box && ['x', 'w', 'y', 'h'].every((key) => Math.abs(this.box[key] - box[key]) < 0.01)) {
                return;
            }

            this.pill.style.top = box.y + 'px';
            this.pill.style.height = box.h + 'px';

            this.box = box;
            moved ? this.glide(box) : this.snap(box);
        },

        /** Põe a pílula no lugar na hora, com a largura exata. */
        snap(box) {
            this.pill.style.transition = 'none';
            this.pill.style.width = box.w + 'px';
            this.pill.style.transform = 'translateX(' + box.x + 'px)';
            this.pill.hidden = false;
            this.pill.getBoundingClientRect();
        },

        /** Desliza: a largura de agora vira escala; cliques seguidos só trocam o alvo, e a transição parte de onde a pílula está. */
        glide(box) {
            this.pill.style.transition = 'transform var(--duration-fast) var(--ease-spring)';
            this.pill.style.transform = 'translateX(' + box.x + 'px) scaleX(' + (box.w / this.pill.offsetWidth) + ')';
        },

        /** Fim da animação: troca a escala pela largura exata, sem transição. */
        settle(event) {
            if (event.propertyName === 'transform' && this.box) {
                this.snap(this.box);
            }
        },
    }));
});
