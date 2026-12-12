import assert from 'node:assert/strict';
import test from 'node:test';
import { INTERVAL_MS, KEY, createActivity, lastSignal, shouldSend } from '../../resources/js/activity.js';

test('shouldSend: manda no primeiro uso, só depois de 60 s e só com a aba visível', () => {
    const casos = [
        [{ now: 1000, last: null, visible: true }, true],
        [{ now: 1000 + INTERVAL_MS, last: 1000, visible: true }, true],
        [{ now: 1000 + INTERVAL_MS - 1, last: 1000, visible: true }, false],
        [{ now: 600_000, last: 1000, visible: false }, false],
        [{ now: 600_000, last: null, visible: false }, false],
        [{ now: 600_000, last: 1000, visible: true }, true],
    ];

    for (const [entrada, esperado] of casos) assert.equal(shouldSend(entrada), esperado, JSON.stringify(entrada));
});

test('lastSignal: vale o mais recente das duas fontes e ignora lixo e hora no futuro', () => {
    const casos = [
        [[null, null, 5000], null],
        [[1000, null, 5000], 1000],
        [[1000, '3000', 5000], 3000],
        [[4000, '3000', 5000], 4000],
        [[null, 'abc', 5000], null],
        [[null, '9000', 5000], null],
        [[1000, '9000', 5000], 1000],
    ];

    for (const [args, esperado] of casos) assert.equal(lastSignal(...args), esperado, JSON.stringify(args));
});

function harness({ storage } = {}) {
    const h = { t: 1_000_000, visible: true, signedIn: true, sent: 0, store: new Map() };
    h.storage = storage ?? (() => ({ getItem: (k) => h.store.get(k) ?? null, setItem: (k, v) => h.store.set(k, v) }));
    h.onUse = createActivity({ now: () => h.t, visible: () => h.visible, signedIn: () => h.signedIn, storage: h.storage, send: () => h.sent++ });

    return h;
}

test('uso contínuo manda no máximo um sinal por minuto; parado, nenhum', () => {
    const h = harness();

    for (let s = 0; s < 180; s++) {
        h.onUse({ isTrusted: true });
        h.t += 1000;
    }

    assert.equal(h.sent, 3);

    h.t += 20 * 60_000;
    assert.equal(h.sent, 3);
});

test('depois de 10 min parado, o primeiro movimento manda na hora', () => {
    const h = harness();

    h.onUse({});
    h.t += 10 * 60_000;
    h.onUse({});

    assert.equal(h.sent, 2);
});

test('aba oculta, sem sessão e evento sintético não mandam', () => {
    const h = harness();

    h.visible = false;
    h.onUse({});
    h.visible = true;
    h.signedIn = false;
    h.onUse({});
    h.signedIn = true;
    h.onUse({ isTrusted: false });

    assert.equal(h.sent, 0);
});

test('outra aba que acabou de mandar segura esta; localStorage bloqueado, cada aba manda a sua', () => {
    const h = harness();

    h.store.set(KEY, String(h.t - 10_000));
    h.onUse({});
    assert.equal(h.sent, 0);

    const blocked = harness({ storage: () => { throw new Error('SecurityError'); } });

    assert.doesNotThrow(() => blocked.onUse({}));
    assert.equal(blocked.sent, 1);
    blocked.t += 1000;
    blocked.onUse({});
    assert.equal(blocked.sent, 1);
});
