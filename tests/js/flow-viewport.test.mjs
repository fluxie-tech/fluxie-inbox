import assert from 'node:assert/strict';
import { test } from 'node:test';
import { startWhenDesktop } from '../../resources/js/flow-editor/viewport.js';

const fakeQuery = (matches) => {
    const listeners = new Set();

    return {
        matches,
        addEventListener: (_, fn) => listeners.add(fn),
        removeEventListener: (_, fn) => listeners.delete(fn),
        set(value) {
            this.matches = value;
            [...listeners].forEach((fn) => fn({ matches: value }));
        },
        count: () => listeners.size,
    };
};

test('tela larga inicia o editor na hora', () => {
    let started = 0;

    startWhenDesktop(fakeQuery(true), () => started++);

    assert.equal(started, 1);
});

test('tela estreita só inicia ao ficar larga, uma vez, e voltar a estreitar não reinicia nem desfaz', () => {
    const query = fakeQuery(false);
    let started = 0;

    startWhenDesktop(query, () => started++);
    assert.equal(started, 0);

    query.set(true);
    query.set(false);
    query.set(true);

    assert.equal(started, 1);
    assert.equal(query.count(), 0);
});

test('sair da tela antes de ficar larga cancela a espera (navegação SPA não deixa ouvinte nem inicia editor morto)', () => {
    const query = fakeQuery(false);
    let started = 0;

    const cancel = startWhenDesktop(query, () => started++);
    cancel();
    query.set(true);

    assert.equal(started, 0);
    assert.equal(query.count(), 0);
});
