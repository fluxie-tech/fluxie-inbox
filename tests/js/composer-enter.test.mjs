import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// O Enter do compositor: no desktop envia (Shift+Enter quebra a linha); no toque (ponteiro grosso) quebra a linha e o envio é pelo botão.
const factories = {};
let initHandler;
let coarse = false;

const originalDocument = globalThis.document;
const originalWindow = globalThis.window;

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; }, querySelector: () => null };
globalThis.window = {
    localStorage: { getItem: () => null, setItem() {}, removeItem() {} },
    matchMedia: (query) => ({ matches: coarse && query === '(pointer: coarse)' }),
    Alpine: { data: (name, factory) => { factories[name] = factory; } },
};

await import('../../resources/js/composer-mode.js');

after(() => {
    for (const [nome, original] of [['document', originalDocument], ['window', originalWindow]]) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

let nextTicket = 1;

// Cada abertura é de um ticket novo: o foco só vale na primeira abertura do ticket (ver `lastOpenedTicket`).
const open = () => {
    initHandler();

    const calls = { send: 0, focus: 0 };
    const field = { value: 'olá', selectionStart: 3, selectionEnd: 3, tagName: 'TEXTAREA', focus: () => calls.focus++, dispatchEvent() {}, setSelectionRange() {} };
    const composer = factories.composerMode({ draft: '', attachments: [], send: () => { calls.send++; return Promise.resolve(); } }, nextTicket++, 2);

    composer.$el = { querySelector: () => field };
    composer.$dispatch = () => {};
    composer.$nextTick = (fn) => fn();
    document.activeElement = null;
    composer.init();

    return { composer, calls };
};

const settle = () => new Promise((resolve) => setImmediate(resolve));

const cenarios = {
    'desktop: Enter envia': { touch: false, shiftKey: false, uploading: 0, sends: 1, prevented: 1 },
    'desktop: Shift+Enter quebra a linha': { touch: false, shiftKey: true, uploading: 0, sends: 0, prevented: 0 },
    'desktop: Enter com arquivo subindo não envia': { touch: false, shiftKey: false, uploading: 1, sends: 0, prevented: 1 },
    'toque: Enter quebra a linha e não envia': { touch: true, shiftKey: false, uploading: 0, sends: 0, prevented: 0 },
    'toque: Shift+Enter quebra a linha': { touch: true, shiftKey: true, uploading: 0, sends: 0, prevented: 0 },
};

for (const [nome, c] of Object.entries(cenarios)) {
    test(`Enter no compositor — ${nome}`, async () => {
        coarse = c.touch;

        const { composer, calls } = open();
        let prevented = 0;

        composer.enter({ preventDefault: () => prevented++, shiftKey: c.shiftKey }, c.uploading);
        await settle();

        assert.equal(calls.send, c.sends);
        assert.equal(prevented, c.prevented);
    });
}

test('no toque o campo não recebe o foco ao abrir a conversa (o teclado não sobe); no desktop recebe', async () => {
    coarse = true;

    const touch = open();

    assert.equal(touch.calls.focus, 0);

    coarse = false;

    const desktop = open();

    assert.equal(desktop.calls.focus, 1);
});

test('o texto-guia da nota cabe no campo estreito do toque; no desktop traz a explicação inteira', () => {
    coarse = true;

    const touch = open();

    touch.composer.mode = 'note';
    assert.equal(touch.composer.placeholder, 'Nota privada');

    coarse = false;

    const desktop = open();

    desktop.composer.mode = 'note';
    assert.equal(desktop.composer.placeholder, 'Nota privada: só a equipe vê');
    desktop.composer.mode = 'reply';
    assert.equal(desktop.composer.placeholder, 'Escreva uma resposta');
});
