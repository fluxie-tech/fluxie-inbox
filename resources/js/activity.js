// Sinal de uso (decisão 25): avisa o servidor (POST /atividade) que há alguém usando o app, para o "Ausente" da Equipe.
// Só manda no primeiro uso real (mouse, teclado, toque, roda) depois de 60 s ou mais do último sinal e com a aba visível;
// parado, nada. Sem timer: só um uso dispara, então não há laço. Requisição do Livewire não é uso.
// Entre abas do mesmo navegador a hora do último sinal fica no localStorage; bloqueado, cada aba manda o seu.

export const INTERVAL_MS = 60_000;
export const KEY = 'fluxie:activity:last';

// A hora gravada no futuro (relógio mudou) não vale: senão travaria o sinal até lá.
export function lastSignal(local, stored, now) {
    const shared = Number(stored);
    const valid = Number.isFinite(shared) && shared > 0 && shared <= now ? shared : null;

    return Math.max(local ?? 0, valid ?? 0) || null;
}

export function shouldSend({ now, last, visible, interval = INTERVAL_MS }) {
    return visible && (last === null || now - last >= interval);
}

export function createActivity({ now, visible, signedIn, storage, send }) {
    let local = null;

    const read = () => {
        try {
            return storage()?.getItem(KEY);
        } catch {
            return null;
        }
    };

    return function onUse(event) {
        // Evento sintético (script, rolagem automática) não é a pessoa.
        if (event?.isTrusted === false || !signedIn() || !visible()) return;

        const at = now();

        // Caminho rápido (pointermove dispara muito): dentro do minuto desta aba não lê o storage.
        if (local !== null && at - local < INTERVAL_MS && at >= local) return;

        if (!shouldSend({ now: at, last: lastSignal(local, read(), at), visible: true })) return;

        local = at;

        try {
            storage()?.setItem(KEY, String(at));
        } catch {
            // storage bloqueado: vale só nesta aba
        }

        send();
    };
}

// Sem `document` (teste no node) só as funções puras existem.
if (typeof document !== 'undefined') {
    const csrf = () => document.querySelector('[data-csrf]')?.getAttribute('data-csrf')
        ?? document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    const onUse = createActivity({
        now: () => Date.now(),
        visible: () => document.visibilityState === 'visible',
        // O meta só existe com sessão (partials/head); sai do login e entra no app com wire:navigate sem recarregar.
        signedIn: () => document.querySelector('meta[name="alert-user"]') !== null,
        storage: () => window.localStorage,
        send: () => {
            fetch('/atividade', {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            }).catch(() => {});
        },
    });

    // Roda e toque em vez de `scroll`: este também dispara quando a página rola sozinha (mensagem nova).
    for (const type of ['pointermove', 'pointerdown', 'keydown', 'touchstart', 'wheel']) {
        document.addEventListener(type, onUse, { passive: true, capture: true });
    }
}
