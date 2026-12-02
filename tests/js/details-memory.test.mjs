import test from 'node:test';
import assert from 'node:assert/strict';

import { readOpen, writeOpen } from '../../resources/js/details-memory.js';

const fakeStorage = () => {
    const map = new Map();

    return { map, getItem: (k) => (map.has(k) ? map.get(k) : null), setItem: (k, v) => map.set(k, String(v)) };
};
const blocked = { getItem() { throw new Error('SecurityError'); }, setItem() { throw new Error('SecurityError'); } };

test('readOpen sem valor guardado devolve o padrão', () => {
    assert.equal(readOpen(fakeStorage(), 'history', true), true);
    assert.equal(readOpen(fakeStorage(), 'notes', false), false);
});

test('readOpen lê 1 como aberto e 0 como fechado, sobre o padrão', () => {
    const storage = fakeStorage();
    storage.setItem('fluxie:details:notes', '1');
    storage.setItem('fluxie:details:tags', '0');

    assert.equal(readOpen(storage, 'notes', false), true);
    assert.equal(readOpen(storage, 'tags', true), false);
});

test('readOpen com storage que lança devolve o padrão', () => {
    assert.equal(readOpen(blocked, 'tags', true), true);
    assert.equal(readOpen(undefined, 'tags', false), false);
});

test('writeOpen grava 1 ou 0 em fluxie:details:<chave>', () => {
    const storage = fakeStorage();
    writeOpen(storage, 'history', true);
    writeOpen(storage, 'notes', false);

    assert.equal(storage.map.get('fluxie:details:history'), '1');
    assert.equal(storage.map.get('fluxie:details:notes'), '0');
});

test('writeOpen engole erro de storage', () => {
    assert.doesNotThrow(() => writeOpen(blocked, 'tags', true));
    assert.doesNotThrow(() => writeOpen(undefined, 'tags', true));
});
