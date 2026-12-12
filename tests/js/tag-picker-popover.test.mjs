import assert from 'node:assert/strict';
import test from 'node:test';

// O componente se registra em 'alpine:init': captura a fábrica com um Alpine de mentira.
let factory;
globalThis.window = { Alpine: { data: (name, fn) => { if (name === 'tagPicker') factory = fn; } } };
globalThis.document = { addEventListener: (_, init) => init() };
await import('../../resources/js/tag-picker.js');

function picker(dataset) {
    const events = [];
    const component = factory();
    component.root = { dataset, dispatchEvent: (event) => events.push(event) };
    component.$wire = { $set() {}, addTag() {} };

    return { component, events };
}

test('escolher uma etiqueta no filtro avisa o popover em volta para fechar', () => {
    const { component, events } = picker({ model: 'tagId' });

    component.pick(7);

    assert.equal(events.length, 1);
    assert.equal(events[0].type, 'popover-close');
    assert.equal(events[0].bubbles, true);
});

test('escolher "Todas as etiquetas" também fecha o popover', () => {
    const { component, events } = picker({ model: 'tagId' });

    component.pick('');

    assert.equal(events[0].type, 'popover-close');
});
