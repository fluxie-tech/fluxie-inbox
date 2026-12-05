import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Store `openTicket`: a conversa aberta no navegador (destaque do card da Fila sem redesenhar a lista).
const stores = {};
const listeners = {};
const originals = { document: globalThis.document, window: globalThis.window };

globalThis.document = { addEventListener: (event, handler) => { listeners[event] = handler; } };
globalThis.window = {
    addEventListener() {},
    Alpine: {
        store: (name, obj) => {
            if (obj === undefined) return stores[name];
            stores[name] = obj;
            return obj;
        },
    },
};

await import('../../resources/js/open-ticket.js');
listeners['alpine:init']();

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

test('set(5) marca só o 5 como aberto', () => {
    const store = stores.openTicket;

    store.set(5);

    assert.equal(store.is(5), true);
    assert.equal(store.is(6), false);
});

test('set(null) fecha a conversa', () => {
    const store = stores.openTicket;

    store.set(5);
    store.set(null);

    assert.equal(store.is(5), false);
});
