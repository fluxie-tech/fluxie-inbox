// Dica das barras de Relatórios: abre com o mouse e com o foco, fecha ao sair e com Esc (só quando está aberta, para o Esc seguir para outros controles).
// Componente registrado, não expressão em linha: o Alpine do app é a versão CSP e não executa `if` nem objeto em linha.
if (typeof document !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('chartTip', () => ({
            tip: false,

            show() {
                this.tip = true;
            },

            hide() {
                this.tip = false;
            },

            escape(event) {
                if (!this.tip) return;

                this.tip = false;
                event.stopPropagation();
            },
        }));
    });
}
