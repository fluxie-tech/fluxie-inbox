// "há 3 minutos" que continua certo: o servidor desenha o texto uma vez e ele congelaria; aqui o navegador recalcula a partir
// do instante gravado (ISO 8601), a cada 30 s. Usado no sino de alertas (resources/views/livewire/alerts/bell.blade.php) e no card da
// Fila (estilo `narrow`: "há 3 min").

const UNITS = [
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
    ['second', 1],
];

const formatters = {
    long: new Intl.RelativeTimeFormat('pt-BR', { numeric: 'always' }),
    narrow: new Intl.RelativeTimeFormat('pt-BR', { numeric: 'always', style: 'narrow' }),
};

/** O texto relativo de `iso` agora (ou em `now`, para teste). Tem o mesmo formato de App\Support\WaitLabel::narrow no servidor. */
export function label(iso, style, now = Date.now()) {
    const seconds = Math.max(0, Math.round((now - new Date(iso).getTime()) / 1000));

    for (const [unit, size] of UNITS) {
        if (seconds >= size || unit === 'second') {
            return formatters[style].format(-Math.floor(seconds / size), unit);
        }
    }

    return '';
}

/** Um intervalo só para todos os horários da tela: ele para quando o último inscrito sai. */
export function createClock(ms = 30000, timers = { setInterval: (fn, every) => setInterval(fn, every), clearInterval: (id) => clearInterval(id) }) {
    const subscribers = new Set();
    let timer = null;

    // Um inscrito que lança não pode calar os outros da tela.
    const tick = () => subscribers.forEach((entry) => {
        try {
            entry.fn();
        } catch (error) {
            console.error(error);
        }
    });

    return {
        add(fn) {
            const entry = { fn };
            subscribers.add(entry);
            timer ??= timers.setInterval(tick, ms);

            return () => {
                if (! subscribers.delete(entry) || subscribers.size > 0) return;
                timers.clearInterval(timer);
                timer = null;
            };
        },
        tick,
        size: () => subscribers.size,
    };
}

const clock = createClock();

/** Ao voltar à aba o navegador pode ter pausado o intervalo: recalcula já. */
export function onVisibility(state, relogio) {
    if (state === 'visible') relogio.tick();
}

// Sem `document` (testes em node) só a função `label` e o `createClock` interessam.
if (typeof document !== 'undefined') {
    document.addEventListener('visibilitychange', () => onVisibility(document.visibilityState, clock));

    document.addEventListener('alpine:init', () => {
        window.Alpine.data('relativeTime', (iso, style = 'long') => ({
            label: label(iso, style),
            off: null,

            init() {
                this.off = clock.add(() => (this.label = label(iso, style)));
            },

            destroy() {
                this.off?.();
            },
        }));
    });
}
