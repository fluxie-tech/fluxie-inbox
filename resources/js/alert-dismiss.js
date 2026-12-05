// O ✕ da linha dos avisos do topo (`[data-dismiss-all]`, ver resources/views/livewire/alerts/banner.blade.php) dispensa os itens `[data-dismiss]`: esconde a faixa por um tempo e
// ela volta sozinha. A regra de quando a dispensa vale é pura (alerts-rules.js). Só esconde (`data-dismissed` + CSS): o elemento fica no DOM
// porque o som repetido do alerta (alerts.js) depende dele estar lá.
import { DISMISSALS, dismissEntry, isDismissed, nextDismissExpiry } from './alerts-rules';

const keyOf = (kind) => `fluxie-dismiss:${kind}`;
// Sem storage (modo privado, bloqueado), a dispensa vale só nesta visita, em memória.
const memory = new Map();

const storageFor = (kind) => {
    try {
        return DISMISSALS[kind].store === 'session' ? window.sessionStorage : window.localStorage;
    } catch {
        return null;
    }
};

function read(kind) {
    try {
        return JSON.parse(storageFor(kind)?.getItem(keyOf(kind)) ?? 'null') ?? memory.get(kind) ?? null;
    } catch {
        return memory.get(kind) ?? null;
    }
}

function write(kind, entry) {
    memory.set(kind, entry);

    try {
        storageFor(kind)?.setItem(keyOf(kind), JSON.stringify(entry));
    } catch {
        // sem armazenamento: fica só em memória
    }
}

/** A faixa voltou depois de dispensada: `display: none` → visível não é anunciado pelo leitor de tela, então diz em voz baixa. */
function announce(text) {
    let region = document.getElementById('alerts-announce');

    if (!region) {
        region = document.createElement('div');
        region.id = 'alerts-announce';
        region.className = 'sr-only';
        region.setAttribute('role', 'status');
        region.setAttribute('aria-live', 'polite');
        document.body.append(region);
    }

    region.textContent = '';
    setTimeout(() => (region.textContent = `Aviso de volta: ${text}`), 50);
}

let expiry = null;

export function apply() {
    const open = [];

    document.querySelectorAll('[data-dismiss]').forEach((banner) => {
        const kind = banner.dataset.dismiss;
        const was = banner.hasAttribute('data-dismissed');
        const entry = read(kind);
        const now = isDismissed(entry, Date.now(), banner.dataset.signature ?? '', kind);

        banner.toggleAttribute('data-dismissed', now);

        if (now) {
            open.push({ kind, until: entry.until });
        }

        if (was && !now && !banner.hidden) {
            announce(banner.querySelector('strong')?.textContent ?? 'aviso');
        }
    });

    // A dispensa vence sozinha: um único timer para a próxima, sem sondar.
    clearTimeout(expiry);
    const wait = nextDismissExpiry(open, Date.now());
    expiry = wait === null ? null : setTimeout(apply, wait + 20);
}

if (typeof document !== 'undefined') {
    // O ✕ da linha dispensa de uma vez todo aviso que está à vista nela.
    document.addEventListener('click', (event) => {
        const line = event.target instanceof Element && event.target.closest('[data-dismiss-all]') ? event.target.closest('[data-alert-line]') : null;

        line?.querySelectorAll('[data-dismiss]:not([hidden]):not([data-dismissed])').forEach((banner) => {
            const kind = banner.dataset.dismiss;

            if (DISMISSALS[kind]) {
                write(kind, dismissEntry(kind, Date.now(), banner.dataset.signature ?? ''));
            }
        });

        if (line) {
            apply();
        }
    });

    // O Livewire re-renderiza a faixa (Reverb) e o servidor não sabe da dispensa: o morph tira `data-dismissed`. Reaplica ao fim de cada
    // requisição Livewire (sucesso ou falha), antes do próximo quadro; `toggleAttribute` com o valor que já está não gera mutação.
    let frame = null;
    const schedule = () => {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(apply);
    };
    const hook = () => window.Livewire.hook('commit', ({ succeed, fail }) => {
        succeed(schedule);
        fail(schedule);
    });
    window.Livewire ? hook() : document.addEventListener('livewire:init', hook, { once: true });
    document.addEventListener('livewire:navigated', schedule);
    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && schedule());
    window.addEventListener('storage', schedule);
    document.addEventListener('alerts:rendered', schedule);
    apply();
}
