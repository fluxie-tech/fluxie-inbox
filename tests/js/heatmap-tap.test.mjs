import assert from 'node:assert/strict';
import test from 'node:test';
import { cellLabel } from '../../resources/js/chart-tip.js';

const cell = { getAttribute: (name) => (name === 'title' ? 'ter 14h: 12 mensagens' : null) };

test('o toque numa célula do mapa devolve o texto dela', () => {
    assert.equal(cellLabel({ closest: () => cell }), 'ter 14h: 12 mensagens');
});

test('fora de uma célula não devolve nada', () => {
    assert.equal(cellLabel({ closest: () => null }), '');
    assert.equal(cellLabel(null), '');
});
