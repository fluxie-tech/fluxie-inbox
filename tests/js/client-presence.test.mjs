import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Store do "digitando…": set muta o mesmo objeto, sem reatribuir `states` (cada reatribuição reavalia todo card da Fila).
let initHandler;
let store;

const originalDocument = globalThis.document;
const originalWindow = globalThis.window;

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; }, querySelector: () => null };
globalThis.window = { Alpine: { store: (name, value) => { if (value) store = value; return store; } } };

await import('../../resources/js/client-presence.js');
initHandler();

after(() => {
    for (const [nome, original] of [['document', originalDocument], ['window', originalWindow]]) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
    Object.values(store.timers).forEach(clearTimeout);
});

test('set muta o objeto de estados sem reatribuí-lo', () => {
    const states = store.states;

    store.set(1, 'digitando');
    assert.equal(store.states, states);
    assert.equal(store.label(1), 'digitando…');

    store.set(1, 'parou');
    assert.equal(store.states, states);
    assert.equal(store.label(1), '');
});
