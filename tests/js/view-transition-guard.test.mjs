import assert from 'node:assert/strict';
import { test } from 'node:test';
import { isNear, nameNodes, whenSettled } from '../../resources/js/view-transition-guard.js';

const area = { top: 100, bottom: 700 };

for (const [name, rect, expected] of [
    ['card dentro da lista', { top: 300, bottom: 380 }, true],
    ['card cortado na borda de cima', { top: 60, bottom: 140 }, true],
    ['card logo abaixo, dentro da margem', { top: 760, bottom: 840 }, true],
    ['card logo acima, dentro da margem', { top: -20, bottom: 50 }, true],
    ['card longe abaixo', { top: 900, bottom: 980 }, false],
    ['card longe acima', { top: -400, bottom: -320 }, false],
]) {
    test(`isNear: ${name}`, () => {
        assert.equal(isNear(rect, area, 100), expected);
    });
}

test('nameNodes: lê todos os retângulos antes de escrever qualquer nome', () => {
    const log = [];
    const card = (id, rect) => ({
        getBoundingClientRect: () => { log.push('read'); return rect; },
        getAttribute: () => id,
        style: { set viewTransitionName(v) { log.push(`write:${v}`); } },
    });
    const nodes = [card('a', { top: 300, bottom: 380 }), card('b', { top: 5000, bottom: 5080 }), card('c', { top: 400, bottom: 480 })];

    nameNodes(nodes, area);

    assert.deepEqual(log, ['read', 'read', 'read', 'write:a', 'write:none', 'write:c']);
});

const fast = { quiet: 5, ceiling: 300, poll: 5 };

test('whenSettled: sem requisição nem transição, libera depois do silêncio', async () => {
    const start = Date.now();
    await whenSettled({ inflight: 0, active: false }, fast);
    assert.ok(Date.now() - start < 100);
});

test('whenSettled: espera a requisição e a transição acabarem', async () => {
    const state = { inflight: 1, active: false };
    setTimeout(() => { state.inflight = 0; state.active = true; }, 30);
    setTimeout(() => { state.active = false; }, 80);
    const start = Date.now();
    await whenSettled(state, fast);
    assert.ok(Date.now() - start >= 75);
});

test('whenSettled: o teto passa a contar do início da transição', async () => {
    const state = { inflight: 1, active: false };
    setTimeout(() => { state.inflight = 0; state.active = true; }, 30);
    setTimeout(() => { state.active = false; }, 150);
    const start = Date.now();
    await whenSettled(state, { ...fast, ceiling: 60, activeCeiling: 400 });
    assert.ok(Date.now() - start >= 145);
});

test('whenSettled: desiste no teto se algo nunca acaba', async () => {
    const start = Date.now();
    await whenSettled({ inflight: 1, active: false }, { ...fast, ceiling: 60 });
    const waited = Date.now() - start;
    assert.ok(waited >= 55 && waited < 250);
});
