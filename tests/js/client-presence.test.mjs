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

test('seed não sobrescreve o estado que o store já tem', () => {
    store.set(1, 'digitando');
    store.seed({ 1: 'gravando', 2: 'digitando' }, 25);

    assert.equal(store.label(1), 'digitando…');
    assert.equal(store.label(2), 'digitando…');
});

test('seed depois de parou só traz o que o servidor mandou', () => {
    store.set(1, 'digitando');
    store.set(1, 'parou');
    store.seed({}, 25);

    assert.equal(store.label(1), '');
});

test('seed não repõe digitando depois do parou', (t) => {
    t.mock.timers.enable({ apis: ['Date', 'setTimeout'] });

    store.set(1, 'digitando');
    store.set(1, 'parou');
    store.seed({ 1: 'digitando' }, 25);

    assert.equal(store.label(1), '');
});

test('depois do TTL o seed volta a valer', (t) => {
    t.mock.timers.enable({ apis: ['Date', 'setTimeout'] });

    store.set(1, 'digitando');
    store.set(1, 'parou');
    t.mock.timers.tick(26000);
    store.seed({ 1: 'digitando' }, 25);

    assert.equal(store.label(1), 'digitando…');
    store.set(1, 'parou');
});

test('digitando ao vivo depois do parou aparece', () => {
    store.set(1, 'parou');
    store.set(1, 'digitando');

    assert.equal(store.label(1), 'digitando…');
    store.set(1, 'parou');
});

test('vencer o TTL local não bloqueia o seed', (t) => {
    t.mock.timers.enable({ apis: ['Date', 'setTimeout'] });

    store.set(1, 'digitando');
    t.mock.timers.tick(26000);
    store.seed({ 1: 'digitando' }, 25);

    assert.equal(store.label(1), 'digitando…');
    store.set(1, 'parou');
});
