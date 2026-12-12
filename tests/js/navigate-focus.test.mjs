import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Depois do wire:navigate o foco vai ao conteúdo, mas só se caiu no <body>; o primeiro livewire:navigated é a carga da página.
const listeners = [];
const originalDocument = globalThis.document;

globalThis.document = { addEventListener: (event, handler) => listeners.push([event, handler]) };

const { focusContent } = await import('../../resources/js/navigate-focus.js');

after(() => {
    if (originalDocument === undefined) delete globalThis.document;
    else globalThis.document = originalDocument;
});

const page = (activeElement, withMain = true, withTitle = false) => {
    const calls = [];
    const target = { focus: (options) => calls.push(options) };
    const doc = { body: {}, getElementById: () => (withMain ? target : null), querySelector: () => (withTitle ? target : null) };

    doc.activeElement = activeElement === 'body' ? doc.body : activeElement;

    return { doc, calls };
};

for (const [nome, active, withMain, focused] of [
    ['foco no body', 'body', true, 1],
    ['sem foco nenhum', null, true, 1],
    ['foco já num campo', {}, true, 0],
    ['página sem #conteudo', 'body', false, 0],
]) {
    test(`focusContent com ${nome}: ${focused} foco(s)`, () => {
        const { doc, calls } = page(active, withMain);

        focusContent(doc);

        assert.equal(calls.length, focused);
        if (focused) assert.deepEqual(calls[0], { preventScroll: true });
    });
}

test('sem #conteudo (telas de Acesso), o foco vai ao título da página', () => {
    const { doc, calls } = page('body', false, true);

    focusContent(doc);

    assert.deepEqual(calls, [{ preventScroll: true }]);
});

test('o primeiro livewire:navigated (carga da página) não move o foco; os seguintes sim', () => {
    const handler = listeners.find(([event]) => event === 'livewire:navigated')[1];
    const { doc, calls } = page('body');
    const saved = globalThis.document;

    globalThis.document = doc;
    handler();
    assert.equal(calls.length, 0);
    handler();
    assert.equal(calls.length, 1);
    globalThis.document = saved;
});
