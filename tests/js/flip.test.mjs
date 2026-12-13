import assert from 'node:assert/strict';
import { test } from 'node:test';
import { isNear, slide } from '../../resources/js/flip.js';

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

globalThis.getComputedStyle = () => ({ getPropertyValue: () => '' });
globalThis.document = { documentElement: {} };

test('slide: lê todos os topos antes de criar qualquer animação e não lê quem não tinha topo medido', () => {
    const log = [];
    const el = (name, top) => ({ name, getBoundingClientRect: () => { log.push('read ' + name); return { top }; }, animate: () => { log.push('animate ' + name); return {}; } });
    const [a, b, fresh] = [el('a', 100), el('b', 200), el('fresh', 300)];

    slide([a, b, fresh], new Map([[a, 150], [b, 250]]));

    assert.deepEqual(log, ['read a', 'read b', 'animate a', 'animate b']);
});
