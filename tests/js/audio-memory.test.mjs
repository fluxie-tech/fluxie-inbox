import test from 'node:test';
import assert from 'node:assert/strict';

import { KEY_PREFIX, formatTime, recall, recallWave, remember, rememberWave, heard, resumeLabel } from '../../resources/js/audio-memory.js';

const fakeStorage = () => {
    const map = new Map();

    return {
        map,
        getItem: (k) => (map.has(k) ? map.get(k) : null),
        setItem: (k, v) => map.set(k, String(v)),
        removeItem: (k) => map.delete(k),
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

test('remember e heard gravam na chave com prefixo e id da mensagem', () => {
    const s = fakeStorage();
    remember(s, 7, 12);

    assert.equal(KEY_PREFIX, 'fluxie-audio:');
    assert.deepEqual([...s.map.keys()], ['fluxie-audio:7']);

    heard(s, 8);

    assert.deepEqual([...s.map.keys()], ['fluxie-audio:7', 'fluxie-audio:8']);
});

test('formatTime formata m:ss e trata valor inválido como 0:00', () => {
    assert.equal(formatTime(NaN), '0:00');
    assert.equal(formatTime(-3), '0:00');
    assert.equal(formatTime(72), '1:12');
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

test('remember ignora posição não finita', () => {
    const s = fakeStorage();
    remember(s, 7, NaN);

    assert.equal(s.map.size, 0);
});

test('remember com até 1 s apaga a posição guardada', () => {
    const s = fakeStorage();
    remember(s, 7, 30);
    remember(s, 7, 0.5);

    assert.equal(recall(s, 7).at, 0);

    remember(s, 7, 30);
    remember(s, 7, 1);

    assert.equal(recall(s, 7).at, 0);
});

test('remember até 1 s com storage vazio não cria a chave', () => {
    const s = fakeStorage();
    remember(s, 9, 0.5);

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

test('rememberWave e recallWave fazem ida e volta', () => {
    const store = fakeStorage();
    rememberWave(store, 'a', { wave: [0, 50, 99], duration: 12.5 });
    assert.deepEqual(recallWave(store, 'a'), { wave: [0, 50, 99], duration: 12.5 });
    assert.equal(recallWave(store, 'b'), null);
});

test('rememberWave guarda no máximo 300 ondas e tira a mais antiga', () => {
    const store = fakeStorage();
    for (let i = 0; i < 301; i++) rememberWave(store, `m${i}`, { wave: [1], duration: 1 });
    assert.equal(recallWave(store, 'm0'), null);
    assert.notEqual(recallWave(store, 'm1'), null);
    assert.notEqual(recallWave(store, 'm300'), null);
});

test('recallWave com JSON quebrado ou forma inválida vale null', () => {
    const store = fakeStorage();
    store.setItem('fluxie-wave2:x', '{quebrado');
    assert.equal(recallWave(store, 'x'), null);
    store.setItem('fluxie-wave2:y', JSON.stringify({ wave: 'abc', duration: 1 }));
    assert.equal(recallWave(store, 'y'), null);
    store.setItem('fluxie-wave2:z', JSON.stringify({ wave: ['a', 1], duration: 1 }));
    assert.equal(recallWave(store, 'z'), null);
});

test('onda com store nulo não lança', () => {
    assert.doesNotThrow(() => rememberWave(null, 'a', { wave: [1], duration: 1 }));
    assert.equal(recallWave(null, 'a'), null);
});

test('onda gravada pela versão antiga (fluxie-wave:) não é lida', () => {
    const store = fakeStorage();
    store.setItem('fluxie-wave:7', JSON.stringify({ wave: [1, 2, 3], duration: 4 }));
    assert.equal(recallWave(store, '7'), null);
});

test('rememberWave apaga as chaves da versão antiga e o índice antigo', () => {
    const store = fakeStorage();
    store.setItem('fluxie-wave:7', JSON.stringify({ wave: [1, 2, 3], duration: 4 }));
    store.setItem('fluxie-wave-index', JSON.stringify(['7']));
    rememberWave(store, '9', { wave: [1], duration: 1 });
    assert.equal(store.getItem('fluxie-wave:7'), null);
    assert.equal(store.getItem('fluxie-wave-index'), null);
    assert.notEqual(recallWave(store, '9'), null);
});

test('índice antigo corrompido não impede gravar a onda e é apagado', () => {
    const store = fakeStorage();
    store.setItem('fluxie-wave-index', '{oops');
    rememberWave(store, '9', { wave: [1], duration: 1 });
    assert.notEqual(recallWave(store, '9'), null);
    assert.equal(store.getItem('fluxie-wave-index'), null);
});
