import test from 'node:test';
import assert from 'node:assert/strict';

import { labelCloseButtons } from '../../resources/js/toast-position.js';

const button = (label = null) => {
    const attrs = new Map(label === null ? [] : [['aria-label', label]]);

    return { hasAttribute: (n) => attrs.has(n), setAttribute: (n, v) => attrs.set(n, v), get: (n) => attrs.get(n) };
};

test('o X do toast ganha o nome acessível "Fechar" e o que já tem nome fica como está', () => {
    const semNome = button();
    const comNome = button('Dispensar');
    const group = { querySelectorAll: (sel) => (sel === 'ui-close button' ? [semNome, comNome] : []) };

    labelCloseButtons(group);

    assert.equal(semNome.get('aria-label'), 'Fechar');
    assert.equal(comNome.get('aria-label'), 'Dispensar');
});
