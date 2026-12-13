import assert from 'node:assert/strict';
import { test } from 'node:test';
import { isNear } from '../../resources/js/flip.js';

const area = { top: 100, bottom: 700 };

for (const [name, rect, expected] of [
    ['card dentro da lista', { top: 300, bottom: 380 }, true],
    ['card cortado na borda de cima', { top: 60, bottom: 140 }, true],
    ['card logo abaixo, dentro da margem', { top: 760, bottom: 840 }, true],
    ['card logo acima, dentro da margem', { top: -20, bottom: 50 }, true],
    ['card longe abaixo', { top: 900, bottom: 980 }, false],
    ['card longe acima', { top: -400, bottom: -320 }, false],
]) {
    test(`isNear: ${name}`, () => {
        assert.equal(isNear(rect, area, 100), expected);
    });
}
