import assert from 'node:assert/strict';
import test from 'node:test';
import { firstUnreadId, freshCount, isAway, maxId } from '../../resources/js/talk-scroll.js';

test('longe do fim só depois de meia tela, nos dois sinais do scrollTop', () => {
    assert.equal(isAway(0, 600), false);
    assert.equal(isAway(-300, 600), false);
    assert.equal(isAway(-301, 600), true);
    assert.equal(isAway(301, 600), true);
});

test('conta só as mensagens do cliente depois da última vista', () => {
    assert.equal(freshCount([10, 11, 12], 10), 2);
    assert.equal(freshCount([10], 10), 0);
});

test('maxId de lista vazia é 0', () => {
    assert.equal(maxId([]), 0);
    assert.equal(maxId([3, 9, 4]), 9);
});

test('a marca "Novas" vai na primeira das não lidas do fim, e só com todas na tela', () => {
    assert.equal(firstUnreadId([5, 7, 9, 12], 2), 9);
    assert.equal(firstUnreadId([5, 7], 3), null);
    assert.equal(firstUnreadId([5, 7], 0), null);
});
