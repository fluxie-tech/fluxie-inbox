import test from 'node:test';
import assert from 'node:assert/strict';

import { panelPosition } from '../../resources/js/bell-position.js';

test('o painel nasce sob o botão quando cabe na tela', () => {
    assert.deepEqual(panelPosition({ left: 20, bottom: 50 }, 1280), { x: 20, y: 58 });
});

test('com o botão na ponta direita o painel recua para caber na tela', () => {
    // 390 de largura: painel de 374 (100vw - 1rem), colado a 8 px das bordas.
    assert.deepEqual(panelPosition({ left: 334, bottom: 56 }, 390), { x: 8, y: 64 });
    assert.deepEqual(panelPosition({ left: 900, bottom: 56 }, 1000), { x: 608, y: 64 });
});
