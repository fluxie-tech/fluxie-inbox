import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Abas Responder/Nota (WAI-ARIA Tabs): setas, Home e End trocam de aba e o foco vai para a aba escolhida, não para o campo.
const factories = {};
let initHandler;

const originalDocument = globalThis.document;
const originalWindow = globalThis.window;

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; } };
globalThis.window = { localStorage: { getItem: () => null, setItem() {}, removeItem() {} }, Alpine: { data: (name, factory) => { factories[name] = factory; } } };

await import('../../resources/js/composer-mode.js');
initHandler();

after(() => {
    for (const [nome, original] of [['document', originalDocument], ['window', originalWindow]]) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const press = (key, from) => {
    const focused = [];
    const tabs = { reply: { focus: () => focused.push('reply') }, note: { focus: () => focused.push('note') } };
    const field = { value: '', focus: () => focused.push('field'), dispatchEvent() {} };
    const composer = factories.composerMode({ draft: '' }, 1, 2);
    const prevented = [];

    composer.$el = { querySelector: () => field };
    composer.$root = composer.$el;
    composer.$nextTick = () => {};
    composer.$dispatch = () => {};
    composer.init();
    composer.mode = from;
    focused.length = 0;
    composer.tabKeys({ key, preventDefault: () => prevented.push(true), currentTarget: { querySelector: (selector) => tabs[selector.match(/mode-(\w+)/)[1]] } });

    return { mode: composer.mode, focused, prevented: prevented.length };
};

for (const [key, from, mode, focused] of [
    ['ArrowRight', 'reply', 'note', 'note'],
    ['ArrowDown', 'reply', 'note', 'note'],
    ['End', 'reply', 'note', 'note'],
    ['ArrowLeft', 'note', 'reply', 'reply'],
    ['ArrowUp', 'note', 'reply', 'reply'],
    ['Home', 'note', 'reply', 'reply'],
    ['ArrowRight', 'note', 'note', 'note'],
]) {
    test(`${key} na aba ${from} leva à aba ${mode} com o foco nela`, () => {
        const result = press(key, from);

        assert.equal(result.mode, mode);
        assert.equal(result.focused.at(-1), focused);
        assert.equal(result.prevented, 1);
    });
}

test('outra tecla não troca de aba nem segura o evento', () => {
    const result = press('a', 'reply');

    assert.deepEqual(result, { mode: 'reply', focused: [], prevented: 0 });
});
