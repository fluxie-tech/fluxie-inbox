import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Painel que abre longe do clique: rola até o começo dele e põe o foco no título, para o teclado e o leitor de tela seguirem dali.
const components = {};
const originals = { document: globalThis.document, window: globalThis.window, requestAnimationFrame: globalThis.requestAnimationFrame };
let reduced = false;

globalThis.window = {
    Alpine: { data: (name, factory) => { components[name] = factory; } },
    matchMedia: () => ({ matches: reduced }),
};
globalThis.document = { addEventListener: (event, handler) => { if (event === 'alpine:init') handler(); } };
globalThis.requestAnimationFrame = (callback) => callback();

await import('../../resources/js/focus-on-render.js');

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

function reveal(heading) {
    const log = [];
    const el = { scrollIntoView: (options) => log.push(['scroll', options]), querySelector: (selector) => (selector === 'h2' ? heading?.(log) ?? null : null) };
    Object.assign(components.revealOnRender(), { $el: el }).init();

    return log;
}

const titulo = (log) => ({ focus: (options) => log.push(['focus', options]) });

test('revealOnRender rola até o começo do painel e foca o título sem rolar de novo', () => {
    reduced = false;

    assert.deepEqual(reveal(titulo), [['scroll', { block: 'start', behavior: 'smooth' }], ['focus', { preventScroll: true }]]);
});

test('revealOnRender não anima com movimento reduzido', () => {
    reduced = true;

    assert.deepEqual(reveal(titulo)[0], ['scroll', { block: 'start', behavior: 'auto' }]);
});

test('revealOnRender num aviso sem título só rola', () => {
    assert.equal(reveal(null).length, 1);
});
