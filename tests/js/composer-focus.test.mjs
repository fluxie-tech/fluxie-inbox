import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Foco do compositor: o campo vem do footer (que o assumir não troca) e a nota salva devolve o foco ao campo.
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

const settle = () => new Promise((resolve) => setImmediate(resolve));

test('field() acha o textarea do footer mesmo com $root apontando para um bloco trocado', () => {
    const novo = { value: '' };
    const velho = { value: '' };
    const composer = factories.composerMode({}, 1, 2);

    composer.$el = { querySelector: () => novo };
    composer.$nextTick = () => {};
    composer.init();
    composer.$root = { querySelector: () => velho };

    assert.equal(composer.field(), novo);
});

const noteComposer = (saveNote) => {
    let focus = 0;
    const field = { value: 'nota', focus: () => focus++ };
    const composer = factories.composerMode({ saveNote, draft: '' }, 1, 2);

    composer.$el = { querySelector: () => field };
    composer.$root = composer.$el;
    composer.$nextTick = () => {};
    composer.$dispatch = () => {};
    composer.init();
    composer.$nextTick = (fn) => fn();
    composer.mode = 'note';

    return { composer, focused: () => focus };
};

test('nota salva devolve o foco ao campo', async () => {
    const { composer, focused } = noteComposer(() => Promise.resolve());

    composer.submit();
    await settle();

    assert.equal(focused(), 1);
});

test('nota recusada não move o foco', async () => {
    const { composer, focused } = noteComposer(() => Promise.reject(new Error('recusada')));

    composer.submit();
    await settle();

    assert.equal(focused(), 0);
});
