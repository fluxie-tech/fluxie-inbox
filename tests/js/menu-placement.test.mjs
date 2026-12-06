import assert from 'node:assert/strict';
import test from 'node:test';
import { placeBar, placeFloaters, placeMenu } from '../../resources/js/menu-placement.js';

const VIEW = { viewportWidth: 1000, viewportHeight: 800 };
const MENU = { menuWidth: 150, menuHeight: 100 };

test('placeMenu: com espaço abaixo, abre abaixo do botão e alinhado à direita dele', () => {
    const r = placeMenu({ button: { top: 100, bottom: 120, right: 500 }, ...MENU, area: { top: 0, bottom: 700 }, ...VIEW });

    assert.deepEqual(r, { top: 124, left: 350, above: false });
});

test('placeMenu: perto do rodapé da área, abre acima do botão', () => {
    const r = placeMenu({ button: { top: 640, bottom: 660, right: 500 }, ...MENU, area: { top: 0, bottom: 700 }, ...VIEW });

    assert.deepEqual(r, { top: 536, left: 350, above: true });
});

test('placeMenu: sem área usa a viewport como limite', () => {
    const r = placeMenu({ button: { top: 760, bottom: 780, right: 500 }, ...MENU, area: null, ...VIEW });

    assert.equal(r.above, true);
    assert.equal(r.top, 656);
});

test('placeMenu: sem espaço à esquerda o menu fica a uma margem da borda', () => {
    const r = placeMenu({ button: { top: 100, bottom: 120, right: 60 }, ...MENU, area: { top: 0, bottom: 700 }, ...VIEW });

    assert.equal(r.left, 8);
});

test('placeMenu: sem espaço à direita o menu não passa da viewport', () => {
    const r = placeMenu({ button: { top: 100, bottom: 120, right: 1000 }, ...MENU, area: { top: 0, bottom: 700 }, ...VIEW });

    assert.equal(r.left, 842);
});

test('placeMenu: menu mais alto que a área nunca sobe acima do teto', () => {
    const r = placeMenu({ button: { top: 100, bottom: 120, right: 500 }, menuWidth: 150, menuHeight: 900, area: { top: 50, bottom: 700 }, ...VIEW });

    assert.equal(r.top, 58);
});

const BAR = { barWidth: 200, barHeight: 32, viewportWidth: 1000 };
const FACE = { top: 100, bottom: 124, left: 400, right: 424 };

test('placeBar: na saída alinha à direita da carinha e cresce da direita; na entrada alinha à esquerda', () => {
    assert.deepEqual(placeBar({ button: FACE, ...BAR, out: true }), { top: 96, left: 224, origin: 'right' });
    assert.deepEqual(placeBar({ button: FACE, ...BAR, out: false }), { top: 96, left: 400, origin: 'left' });
});

test('placeBar: nunca sai da tela', () => {
    assert.equal(placeBar({ button: { ...FACE, left: 950, right: 974 }, ...BAR, out: false }).left, 792);
    assert.equal(placeBar({ button: { ...FACE, left: 26, right: 50 }, ...BAR, out: true }).left, 8);
});

test('placeMenu nunca sai da tela: botão a 1 px da borda direita', () => {
    const view = { viewportWidth: 1280, viewportHeight: 800 };

    for (const right of [1279, 1280, 1300, 200, 100]) {
        const r = placeMenu({ button: { top: 100, bottom: 120, right }, menuWidth: 209, menuHeight: 100, area: null, ...view });

        assert.ok(r.left >= 8 && r.left + 209 <= 1280 - 8, `right=${right} left=${r.left}`);
    }
});

test('placeMenu: menu mais largo que a tela fica na margem', () => {
    const r = placeMenu({ button: { top: 100, bottom: 120, right: 300 }, menuWidth: 500, menuHeight: 100, area: null, viewportWidth: 400, viewportHeight: 800 });

    assert.equal(r.left, 8);
});

const BUBBLE = { top: 100, bottom: 140, left: 20, right: 300 };

test('placeFloaters: bolha do cliente põe a reação à direita, centrada, e o menu no canto de dentro', () => {
    const r = placeFloaters({ bubble: BUBBLE, out: false, round: false, area: null, viewportWidth: 1000 });

    assert.deepEqual(r, { menu: { top: 104, left: 264, visible: true }, react: { top: 108, left: 304, visible: true } });
});

test('placeFloaters: sobre mídia o menu redondo tem 24 px', () => {
    const r = placeFloaters({ bubble: BUBBLE, out: false, round: true, area: null, viewportWidth: 1000 });

    assert.equal(r.menu.left, 272);
    assert.equal(r.menu.visible, true);
    assert.equal(r.react.visible, true);
});

test('placeFloaters: bolha da equipe põe a reação à esquerda', () => {
    const r = placeFloaters({ bubble: { ...BUBBLE, left: 600, right: 900 }, out: true, round: false, area: null, viewportWidth: 1000 });

    assert.equal(r.react.left, 572);
    assert.equal(r.menu.visible, true);
    assert.equal(r.react.visible, true);
});

test('placeFloaters: a reação não sai da tela', () => {
    const r = placeFloaters({ bubble: { ...BUBBLE, right: 990 }, out: false, round: false, area: null, viewportWidth: 1000 });

    assert.equal(r.react.left, 1000 - 24 - 8);
    assert.equal(r.menu.visible, true);
    assert.equal(r.react.visible, true);
});

test('placeFloaters: flutuante fora da área rolável fica invisível', () => {
    const abaixo = placeFloaters({ bubble: BUBBLE, out: false, round: false, area: { top: 120, bottom: 500 }, viewportWidth: 1000 });

    assert.equal(abaixo.menu.visible, false);
    assert.equal(abaixo.react.visible, false);

    const cortado = placeFloaters({ bubble: BUBBLE, out: false, round: false, area: { top: 0, bottom: 130 }, viewportWidth: 1000 });

    assert.equal(cortado.menu.visible, true);
    assert.equal(cortado.react.visible, false);
});
