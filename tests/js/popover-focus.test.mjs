import assert from 'node:assert/strict';
import test from 'node:test';

// O componente se registra em 'alpine:init': captura a fábrica com um Alpine de mentira.
let factory;
globalThis.window = { Alpine: { data: (name, fn) => { if (name === 'popover') factory = fn; } } };
globalThis.document = { addEventListener: (_, init) => init() };
await import('../../resources/js/popover.js');

test('abrir o popover leva o foco ao primeiro campo do painel assim que o Alpine abre o painel', () => {
    const focused = [];
    const field = { focus: () => focused.push('campo') };
    const panel = { offsetParent: {}, querySelector: () => field };
    const component = factory();
    let tick;
    component.root = { querySelector: () => panel };
    component.$nextTick = (fn) => { tick = fn; };

    component.show();

    assert.equal(component.open, true);
    assert.deepEqual(focused, []);

    tick();

    assert.deepEqual(focused, ['campo']);
});
