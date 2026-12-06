import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Gancho `morph.updating`: resposta para componente cuja raiz já saiu do documento não é aplicada.
let hook = null;
const originals = { document: globalThis.document, window: globalThis.window };

globalThis.document = { addEventListener: () => {} };
globalThis.window = { Livewire: { hook: (nome, fn) => { if (nome === 'morph.updating') hook = fn; } } };

await import('../../resources/js/skip-detached-morph.js');

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const chama = (el, component) => {
    let pulou = 0;
    hook({ el, component, skip: () => { pulou++; } });
    return pulou;
};

test('raiz desconectada: pula o morph', () => {
    const raiz = { isConnected: false };

    assert.equal(chama(raiz, { el: raiz }), 1);
});

test('raiz conectada: não pula', () => {
    const raiz = { isConnected: true };

    assert.equal(chama(raiz, { el: raiz }), 0);
});

test('elemento filho: não pula', () => {
    const raiz = { isConnected: false };

    assert.equal(chama({ isConnected: false }, { el: raiz }), 0);
});
