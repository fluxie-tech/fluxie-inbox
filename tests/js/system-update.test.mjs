import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isComingUp } from '../../resources/js/system-update.js';

test('sem rede e respostas do proxy enquanto o app reinicia contam como "ainda subindo"', () => {
    assert.equal(isComingUp(0, null), true);
    assert.equal(isComingUp(502, 'text/html'), true);
    assert.equal(isComingUp(503, null), true);
    assert.equal(isComingUp(504, null), true);
});

test('o 404 do proxy (text/plain) conta; o 404 do app (HTML ou JSON) não', () => {
    assert.equal(isComingUp(404, 'text/plain; charset=utf-8'), true);
    assert.equal(isComingUp(404, null), true);
    assert.equal(isComingUp(404, 'text/html; charset=UTF-8'), false);
    assert.equal(isComingUp(404, 'application/json'), false);
});

test('erros do próprio app seguem o caminho normal do Livewire', () => {
    for (const status of [403, 419, 422, 500]) {
        assert.equal(isComingUp(status, 'text/html'), false, String(status));
    }
});
