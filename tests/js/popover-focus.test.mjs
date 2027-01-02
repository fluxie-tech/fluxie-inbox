import assert from 'node:assert/strict';
import test from 'node:test';

// O componente se registra em 'alpine:init': captura a fábrica com um Alpine de mentira.
let factory;
globalThis.window = { Alpine: { data: (name, fn) => { if (name === 'popover') factory = fn; } } };
const style = {};
globalThis.document = { addEventListener: (_, init) => init(), documentElement: { style: { setProperty: (name, value) => { style[name] = value; } } } };
await import('../../resources/js/popover.js');

test('abrir o popover leva o foco ao primeiro campo do painel assim que o Alpine abre o painel', () => {
    const focused = [];
    const field = { focus: () => focused.push('campo') };
    const panel = { offsetParent: {}, querySelector: () => field, getBoundingClientRect: () => ({ top: 92 }) };
    const component = factory();
    let tick;
    component.root = { querySelector: () => panel };
    component.$nextTick = (fn) => { tick = fn; };

    component.show();

    assert.equal(component.open, true);
    assert.deepEqual(focused, []);

    tick();

    assert.deepEqual(focused, ['campo']);
    assert.deepEqual(style, { '--popover-top': '92px' });
});

test('Esc com o popover aberto fecha só ele; fechado, deixa passar', () => {
    const component = factory();
    const event = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    component.root = { querySelector: () => null };

    component.escape(event);
    assert.equal(event.defaultPrevented, false);

    component.open = true;
    component.escape(event);
    assert.equal(component.open, false);
    assert.equal(event.defaultPrevented, true);
});
