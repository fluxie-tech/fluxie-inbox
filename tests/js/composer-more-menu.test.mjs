import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Menu "+" do compositor no toque e o contador perto do limite.
const factories = {};
let initHandler;

const originalDocument = globalThis.document;
const originalWindow = globalThis.window;

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; }, querySelector: () => null };
globalThis.window = { Echo: { private: () => ({ listen() { return this; } }) }, Livewire: { on() {} }, localStorage: { getItem: () => null, setItem() {}, removeItem() {} }, sessionStorage: { getItem: () => null, setItem() {} }, Alpine: { data: (name, factory) => { factories[name] = factory; } } };

await import('../../resources/js/composer-mode.js');

after(() => {
    for (const [nome, original] of [['document', originalDocument], ['window', originalWindow]]) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const open = ({ limit = '100' } = {}) => {
    initHandler();

    const clicks = { picker: 0 };
    const field = { value: '', selectionStart: 0, selectionEnd: 0, tagName: 'TEXTAREA', setSelectionRange() {}, focus() {}, dispatchEvent() {} };
    const picker = { click: () => clicks.picker++ };
    const composer = factories.composerMode({ draft: '', attachments: [], quickReplyList: () => Promise.resolve([]) }, 1, 2);

    composer.$el = { dataset: { limit }, querySelector: (selector) => (selector === 'textarea' ? field : (selector === 'input[type="file"]' ? picker : null)) };
    composer.$dispatch = () => {};
    composer.$nextTick = () => {};
    composer.init();

    return { composer, field, clicks };
};

test('Nota privada pelo menu troca o modo e fecha o menu; de novo, volta para Mensagem', () => {
    const { composer } = open();

    composer.toggleMore();
    assert.equal(composer.moreOpen, true);

    composer.moreMode();
    assert.equal(composer.mode, 'note');
    assert.equal(composer.moreOpen, false);

    composer.toggleMore();
    composer.moreMode();
    assert.equal(composer.mode, 'reply');
});

test('Anexar pelo menu abre o seletor de arquivos e fecha o menu', () => {
    const { composer, clicks } = open();

    composer.toggleMore();
    composer.moreAttach();

    assert.equal(clicks.picker, 1);
    assert.equal(composer.moreOpen, false);
});

test('Respostas rápidas pelo menu fecha o "+" e abre a lista', () => {
    const { composer } = open();

    composer.toggleMore();
    composer.moreQuick();

    assert.equal(composer.moreOpen, false);
    assert.equal(composer.quickMenuOpen, true);
});

test('o contador aparece a 90 % do limite do footer e marca quando passa', () => {
    const { composer, field } = open({ limit: '100' });

    field.value = 'a'.repeat(89);
    composer.sync();
    assert.equal(composer.nearLimit, false);

    field.value = 'a'.repeat(90);
    composer.sync();
    assert.equal(composer.nearLimit, true);
    assert.equal(composer.overLimit, false);
    assert.equal(composer.counter, '90 / 100');

    field.value = 'a'.repeat(101);
    composer.sync();
    assert.equal(composer.overLimit, true);
});

test('sem MediaRecorder o microfone não aparece', () => {
    const { composer } = open();

    assert.equal(composer.canRecord, false);
});
