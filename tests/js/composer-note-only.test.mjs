import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Conversa de outra pessoa: o compositor só aceita nota privada (a barra pede "Assumir de <nome>" para escrever ao cliente).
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

const mount = (noteOnly) => {
    const field = { value: '', focus() {}, dispatchEvent() {} };
    const composer = factories.composerMode({ draft: '', attachments: [] }, 1, 2, noteOnly);

    composer.$el = { querySelector: () => field };
    composer.$root = composer.$el;
    composer.$nextTick = (fn) => fn();
    composer.$dispatch = () => {};
    composer.init();

    return composer;
};

test('só nota: abre em Nota privada e não volta para Responder', () => {
    const composer = mount(true);

    assert.equal(composer.mode, 'note');

    composer.toggle('reply');

    assert.equal(composer.mode, 'note');
});

test('sem a trava, abre em Responder', () => {
    assert.equal(mount(false).mode, 'reply');
});
