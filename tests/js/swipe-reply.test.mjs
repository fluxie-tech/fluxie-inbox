import assert from 'node:assert/strict';
import test from 'node:test';
import { SWIPE_REPLY_PX, swipeAxis } from '../../resources/js/context-menu-helpers.js';

test('o gesto só decide depois de 10 px', () => {
    assert.equal(swipeAxis(6, 3), null);
});

test('para a direita e mais de lado que para cima é deslizar; o resto é rolar', () => {
    assert.equal(swipeAxis(30, 10), 'x');
    assert.equal(swipeAxis(30, 25), 'y');
    assert.equal(swipeAxis(-30, 0), 'y');
    assert.equal(swipeAxis(0, 40), 'y');
});

test('responde a partir de 64 px', () => {
    assert.equal(SWIPE_REPLY_PX, 64);
});
