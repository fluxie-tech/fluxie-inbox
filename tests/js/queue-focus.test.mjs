import assert from 'node:assert/strict';
import test from 'node:test';
import { firstFocusable } from '../../resources/js/queue-focus.js';

test('o foco vai para o primeiro card visível, pulando os do grupo recolhido', () => {
    const hidden = { id: 'na-automacao', offsetParent: null };
    const first = { id: 'primeiro', offsetParent: {} };
    const second = { id: 'segundo', offsetParent: {} };

    assert.equal(firstFocusable([hidden, first, second]), first);
});

test('sem card visível não há para onde focar', () => {
    assert.equal(firstFocusable([{ offsetParent: null }]), null);
    assert.equal(firstFocusable([]), null);
});
