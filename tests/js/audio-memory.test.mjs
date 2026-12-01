import test from 'node:test';
import assert from 'node:assert/strict';

import { KEY_PREFIX, recall, remember, heard, resumeLabel } from '../../resources/js/audio-memory.js';

const fakeStorage = () => {
    const map = new Map();

    return {
        map,
        getItem: (k) => (map.has(k) ? map.get(k) : null),
        setItem: (k, v) => map.set(k, String(v)),
    };
};

const throwing = {
    getItem() {
        throw new Error('bloqueado');
    },
    setItem() {
        throw new Error('bloqueado');
    },
};

const DEFAULT = { heard: false, at: 0 };

test('chave leva o prefixo e o id da mensagem', () => {
    assert.equal(KEY_PREFIX, 'fluxie-audio:');
});

test('recall sem nada devolve o padrão', () => {
    assert.deepEqual(recall(fakeStorage(), 7), DEFAULT);
});

test('recall com JSON inválido devolve o padrão', () => {
    const s = fakeStorage();
    s.setItem('fluxie-audio:7', '{lixo');

    assert.deepEqual(recall(s, 7), DEFAULT);
});

test('recall com at não numérico zera a posição', () => {
    const s = fakeStorage();
    s.setItem('fluxie-audio:7', '{"heard":false,"at":"x"}');

    assert.equal(recall(s, 7).at, 0);
});

test('recall com storage nulo ou que lança devolve o padrão', () => {
    assert.deepEqual(recall(null, 7), DEFAULT);
    assert.deepEqual(recall(throwing, 7), DEFAULT);
});

test('remember guarda a posição e recall a devolve', () => {
    const s = fakeStorage();
    remember(s, 7, 12.4);

    assert.equal(recall(s, 7).at, 12.4);
});

test('remember ignora posição inválida ou até 1 s', () => {
    const s = fakeStorage();
    remember(s, 7, NaN);
    remember(s, 7, 0.5);
    remember(s, 7, 1);

    assert.equal(s.map.size, 0);
});

test('heard marca ouvido e zera a posição; remember depois mantém heard', () => {
    const s = fakeStorage();
    remember(s, 7, 30);
    heard(s, 7);

    assert.deepEqual(recall(s, 7), { heard: true, at: 0 });

    remember(s, 7, 5);

    assert.deepEqual(recall(s, 7), { heard: true, at: 5 });
});

test('storage que lança nunca propaga erro', () => {
    assert.doesNotThrow(() => remember(throwing, 7, 12));
    assert.doesNotThrow(() => heard(throwing, 7));
    assert.doesNotThrow(() => remember(null, 7, 12));
});

test('resumeLabel mostra onde continua', () => {
    assert.equal(resumeLabel(72), 'continua em 1:12');
    assert.equal(resumeLabel(1), '');
});
