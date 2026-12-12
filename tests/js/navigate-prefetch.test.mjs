import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// O foco (Tab) num link `wire:navigate.hover` não pode pré-carregar a página: só o mouse.
let focus = null;
const original = globalThis.document;

globalThis.document = { addEventListener: (event, handler, capture) => { if (event === 'focus' && capture === true) focus = handler; } };

await import('../../resources/js/navigate-prefetch.js');

after(() => {
    if (original === undefined) delete globalThis.document;
    else globalThis.document = original;
});

for (const [comHover, barrado] of [[true, true], [false, false]]) {
    test(`foco num elemento ${comHover ? 'com' : 'sem'} wire:navigate.hover ${barrado ? 'não chega ao Livewire' : 'segue normal'}`, () => {
        let parado = false;
        // O seletor que o módulo pergunta é o do atributo; só o elemento com o atributo responde que casa.
        const event = { target: { matches: (seletor) => comHover && seletor.includes('navigate') }, stopImmediatePropagation: () => { parado = true; } };

        focus(event);

        assert.equal(parado, barrado);
    });
}
