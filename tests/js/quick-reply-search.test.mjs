import assert from 'node:assert/strict';
import test from 'node:test';
import { createQuickReplyCache, filterQuickReplies, quickReplyQuery } from '../../resources/js/quick-reply-search.js';

test('quickReplyQuery: só o campo inteiro /prefixo, em minúsculas', () => {
    assert.equal(quickReplyQuery('/pr'), 'pr');
    assert.equal(quickReplyQuery('/PR'), 'pr');
    assert.equal(quickReplyQuery('/'), '');
    assert.equal(quickReplyQuery('/a_b-1'), 'a_b-1');

    for (const draft of ['/pr agora', 'pr', ' /pr', '/pré', 'oi /pr', '/pr\n']) {
        assert.equal(quickReplyQuery(draft), null, JSON.stringify(draft));
    }
});

const reply = (shortcut, id) => ({ id, shortcut, body: `texto ${shortcut}` });

test('filterQuickReplies: prefixo literal, ordem recebida, no máximo 6', () => {
    const three = [reply('horario', 1), reply('prazo', 2), reply('preco', 3)];

    assert.deepEqual(filterQuickReplies(three, '/pr').map((r) => r.shortcut), ['prazo', 'preco']);

    const eight = Array.from({ length: 8 }, (_, i) => reply(`a${i}`, i));

    assert.deepEqual(filterQuickReplies(eight, '/').map((r) => r.id), [0, 1, 2, 3, 4, 5]);
    assert.deepEqual(filterQuickReplies([reply('abc', 1), reply('a_x', 2)], '/a_').map((r) => r.shortcut), ['a_x']);
    assert.deepEqual(filterQuickReplies(three, 'pr'), []);
    assert.deepEqual(filterQuickReplies(three, '/pr x'), []);
});

const settle = () => new Promise((resolve) => setImmediate(resolve));

test('cache busca uma vez', async () => {
    let calls = 0;
    const cache = createQuickReplyCache();
    const fetch = () => { calls++; return Promise.resolve([1]); };

    assert.deepEqual(await cache.get(fetch), [1]);
    assert.deepEqual(await cache.get(fetch), [1]);
    assert.equal(calls, 1);
});

test('busca em curso é reaproveitada', async () => {
    let calls = 0;
    const cache = createQuickReplyCache();
    const fetch = () => { calls++; return Promise.resolve([1]); };

    await Promise.all([cache.get(fetch), cache.get(fetch)]);
    assert.equal(calls, 1);
});

test('invalidate faz a próxima abertura buscar', async () => {
    let calls = 0;
    const cache = createQuickReplyCache();
    const fetch = () => { calls++; return Promise.resolve([calls]); };

    await cache.get(fetch);
    cache.invalidate();

    assert.deepEqual(await cache.get(fetch), [2]);
});

test('busca em curso no invalidate não marca a lista como nova', async () => {
    let calls = 0;
    let resolve;
    const cache = createQuickReplyCache();
    const pending = cache.get(() => { calls++; return new Promise((r) => { resolve = r; }); });

    cache.invalidate();
    resolve(['velha']);

    assert.deepEqual(await pending, ['velha'], 'quem pediu recebe a lista');
    await settle();
    await cache.get(() => { calls++; return Promise.resolve(['nova']); });
    assert.equal(calls, 2);
});

test('falha não guarda nada', async () => {
    let calls = 0;
    const cache = createQuickReplyCache();

    await assert.rejects(cache.get(() => { calls++; return Promise.reject(new Error('rede')); }));
    assert.deepEqual(await cache.get(() => { calls++; return Promise.resolve([1]); }), [1]);
    assert.equal(calls, 2);
});
