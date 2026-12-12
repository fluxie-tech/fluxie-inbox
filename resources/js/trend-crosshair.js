// Crosshair da tendência diária (Relatórios): o mouse, o toque e as setas escolhem um dia com resposta medida; o dia sem medição não tem ponto e é pulado.
// `days` é a lista do servidor: { x: posição em % da largura, y: posição em % da altura, label: "27/10", percent: 50 | null }.

const measured = (day) => day.percent !== null;

/** O índice do dia medido mais perto de `x` (em % da largura do gráfico); null se nenhum dia foi medido. */
export function nearest(days, x) {
    let best = null;

    days.forEach((day, i) => {
        if (measured(day) && (best === null || Math.abs(day.x - x) < Math.abs(days[best].x - x))) best = i;
    });

    return best;
}

/** Para onde a tecla leva o crosshair: seta para o próximo dia medido (para na ponta), Home e End para as pontas; outra tecla não move. */
export function step(days, from, key) {
    const indexes = days.flatMap((day, i) => (measured(day) ? [i] : []));

    if (key === 'Home') return indexes[0] ?? from;
    if (key === 'End') return indexes.at(-1) ?? from;

    const next = key === 'ArrowRight' ? indexes.find((i) => i > from) : key === 'ArrowLeft' ? indexes.findLast((i) => i < from) : undefined;

    return next ?? from;
}

/** O que o leitor de tela anuncia no dia: "28/10: 50%, abaixo da meta" (o mesmo valor da tabela do gráfico). */
export function valueText(day, target) {
    return `${day.label}: ${Math.round(day.percent)}%, ${day.percent < target ? 'abaixo da meta' : 'na meta'}`;
}

if (typeof document !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('trendCrosshair', () => ({
            days: [],
            target: 0,
            index: null,
            shown: false,

            init() {
                this.days = JSON.parse(this.$el.dataset.days);
                this.target = Number(this.$el.dataset.target);
                const last = step(this.days, -1, 'End');

                this.index = last === -1 ? null : last;
            },

            // Pelo mouse ou toque: o ponto mais perto do dedo; o toque deixa o crosshair parado até tocar fora.
            point(event) {
                const box = this.$refs.plot.getBoundingClientRect();
                const at = nearest(this.days, ((event.clientX - box.left) / box.width) * 100);

                if (at === null) return;

                this.index = at;
                this.shown = true;
            },

            leave(event) {
                if (event.pointerType === 'mouse') this.shown = false;
            },

            focus() {
                this.shown = true;
            },

            key(event) {
                if (event.key === 'Escape') {
                    this.shown = false;

                    return;
                }

                const next = step(this.days, this.index ?? -1, event.key);

                if (! ['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;

                event.preventDefault();
                this.index = next;
                this.shown = true;
            },

            hide() {
                this.shown = false;
            },

            get day() {
                return this.index === null ? null : this.days[this.index];
            },

            get text() {
                return this.day === null ? '' : valueText(this.day, this.target);
            },

            get tipDay() {
                return this.day?.label ?? '';
            },

            get tipValue() {
                return this.day === null ? '' : `${Math.round(this.day.percent)}% cumprido`;
            },

            get below() {
                return this.day !== null && this.day.percent < this.target;
            },

            // Perto das bordas o balão encosta no gráfico em vez de sair dele; perto do topo ele desce para baixo do ponto.
            get tipStyle() {
                if (this.day === null) return '';

                const side = this.day.x < 30 ? 0 : this.day.x > 70 ? 100 : 50;
                const up = this.day.y > 30 ? 'calc(-100% - 12px)' : '12px';

                return `left: ${this.day.x}%; top: ${this.day.y}%; transform: translate(-${side}%, ${up})`;
            },

            get lineStyle() {
                return this.day === null ? '' : `left: ${this.day.x}%`;
            },

            get markStyle() {
                return this.day === null ? '' : `left: ${this.day.x}%; top: ${this.day.y}%`;
            },
        }));
    });
}
