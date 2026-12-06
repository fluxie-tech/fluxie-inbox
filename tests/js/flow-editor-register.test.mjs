import assert from 'node:assert/strict';
import test from 'node:test';

// O flow-editor.js usa `window` e `document` ao carregar; cada import tem query própria para reexecutar o módulo.
async function load(livewire, tag) {
    const registered = [];
    const listeners = {};

    globalThis.window = { Livewire: livewire, Alpine: { data: (name) => registered.push(name) } };
    globalThis.document = { addEventListener: (type, fn) => (listeners[type] = fn) };
    await import(`../../resources/js/flow-editor.js?${tag}`);

    return { registered, listeners };
}

test('Alpine ainda não iniciado: o flowEditor espera o alpine:init', async () => {
    const { registered, listeners } = await load({}, 'cold');

    assert.deepEqual(registered, []);
    listeners['alpine:init']();
    assert.deepEqual(registered, ['flowEditor']);
});

test('Alpine já iniciado (navegação SPA): o flowEditor registra na hora', async () => {
    const { registered } = await load({ initialRenderIsFinished: true }, 'warm');

    assert.deepEqual(registered, ['flowEditor']);
});
