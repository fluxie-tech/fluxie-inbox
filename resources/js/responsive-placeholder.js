// Campo com dois textos de placeholder: `data-long` a partir de sm (640 px) e `data-short` abaixo (o longo sai cortado no meio num campo de 342 px).
// Uso: <input x-data="responsivePlaceholder" x-bind:placeholder="placeholder" data-long="..." data-short="...">. Alpine CSP: só leitura de propriedade, sem expressão.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('responsivePlaceholder', () => ({
        wide: window.matchMedia('(min-width: 640px)').matches,
        init() {
            window.matchMedia('(min-width: 640px)').addEventListener('change', (event) => {
                this.wide = event.matches;
            });
        },
        get placeholder() {
            return this.wide ? this.$el.dataset.long : this.$el.dataset.short;
        },
    }));
});
