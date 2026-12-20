import assert from 'node:assert/strict';
import test from 'node:test';
import { draftLine } from '../../resources/js/card-draft.js';

test('o rascunho guardado vira uma linha só', () => {
    assert.equal(draftLine(JSON.stringify({ text: 'Olá\n  tudo bem?', at: 1 })), 'Olá tudo bem?');
});

test('sem rascunho, ou só com espaços, fica vazio', () => {
    assert.equal(draftLine(null), '');
    assert.equal(draftLine(JSON.stringify({ text: '   ', at: 1 })), '');
});
