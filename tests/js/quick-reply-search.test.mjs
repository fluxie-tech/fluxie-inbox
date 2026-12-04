import assert from 'node:assert/strict';
import test from 'node:test';
import { filterQuickReplies, quickReplyQuery } from '../../resources/js/quick-reply-search.js';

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
