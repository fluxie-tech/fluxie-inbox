// Memória do áudio no navegador: se já foi ouvido e onde parou. Puro: o `storage` vem por parâmetro (o player passa
// `window.localStorage`), para dar para testar com `node --test tests/js`. Falha de storage nunca propaga.

export const KEY_PREFIX = 'fluxie-audio:';

const DEFAULT = { heard: false, at: 0 };

export function formatTime(seconds) {
    if (!Number.isFinite(seconds) || seconds < 0) {
        return '0:00';
    }

    const whole = Math.floor(seconds);

    return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, '0')}`;
}

export function recall(storage, id) {
    try {
        const saved = JSON.parse(storage.getItem(KEY_PREFIX + id));
        const at = saved?.at;

        return {
            heard: saved?.heard === true,
            at: Number.isFinite(at) && at >= 0 ? at : 0,
        };
    } catch {
        return { ...DEFAULT };
    }
}

function save(storage, id, value) {
    try {
        storage.setItem(KEY_PREFIX + id, JSON.stringify(value));
    } catch {
        // Sem storage (modo privado, cota cheia): segue sem memória.
    }
}

function stored(storage, id) {
    try {
        return storage.getItem(KEY_PREFIX + id) !== null;
    } catch {
        return false;
    }
}

export function remember(storage, id, at) {
    if (!Number.isFinite(at)) {
        return;
    }

    // Até 1 s não é "parou no meio": apaga a posição guardada (mantém `heard`), sem escrever se não há nada guardado.
    if (at <= 1 && !stored(storage, id)) {
        return;
    }

    save(storage, id, { heard: recall(storage, id).heard, at: at <= 1 ? 0 : at });
}

export function heard(storage, id) {
    save(storage, id, { heard: true, at: 0 });
}

export function resumeLabel(at) {
    return at > 1 ? `continua em ${formatTime(at)}` : '';
}
