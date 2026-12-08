import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// `photoPreview`: a prévia da foto leva o foco como a do PDF (X ao abrir, botão de volta ao fechar).
const components = {};
let initAlpine;
const originals = { document: globalThis.document, window: globalThis.window };

globalThis.document = { addEventListener: (event, handler) => { if (event === 'alpine:init') initAlpine = handler; } };
globalThis.window = { Alpine: { data: (name, factory) => { components[name] = factory; } } };

await import('../../resources/js/photo-preview.js');
initAlpine();

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const mount = () => {
    const focused = [];
    const component = components.photoPreview();

    component.$refs = { closer: { focus: () => focused.push('closer') }, opener: { focus: () => focused.push('opener') } };
    component.$nextTick = (callback) => callback();

    return { component, focused };
};

test('show abre a prévia e foca o X no nextTick', () => {
    const { component, focused } = mount();

    component.show();

    assert.equal(component.open, true);
    assert.deepEqual(focused, ['closer']);
});

test('close fecha a prévia e devolve o foco ao botão da foto', () => {
    const { component, focused } = mount();

    component.show();
    component.close();

    assert.equal(component.open, false);
    assert.deepEqual(focused, ['closer', 'opener']);
});

test('Esc com a prévia aberta fecha e devolve o foco; fechada, deixa passar', () => {
    const { component, focused } = mount();
    const event = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };

    component.escape(event);
    assert.equal(event.defaultPrevented, false);

    component.show();
    component.escape(event);

    assert.equal(component.open, false);
    assert.equal(event.defaultPrevented, true);
    assert.equal(focused.at(-1), 'opener');
});
