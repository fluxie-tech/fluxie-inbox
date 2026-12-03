import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Cada player guarda o próprio observer: chave não declarada no x-data vai parar no escopo mais externo e os players
// da conversa passam a dividir o mesmo `visibility`, `resizer` e `onOtherPlay`.
const factories = {};
let initHandler;

const originalDocument = globalThis.document;
const originalWindow = globalThis.window;
const originalObserver = globalThis.IntersectionObserver;
const originalResize = globalThis.ResizeObserver;

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; } };
globalThis.window = {
    localStorage: { getItem: () => null, setItem() {}, removeItem() {} },
    addEventListener() {},
    removeEventListener() {},
    Alpine: { data: (name, factory) => { factories[name] = factory; } },
};

await import('../../resources/js/audio-player.js');
initHandler();

after(() => {
    for (const [nome, original] of [['document', originalDocument], ['window', originalWindow]]) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
    globalThis.IntersectionObserver = originalObserver;
    globalThis.ResizeObserver = originalResize;
});

test('o objeto de dados declara visibility, resizer e onOtherPlay', () => {
    const player = factories.audioPlayer();

    for (const chave of ['visibility', 'resizer', 'onOtherPlay']) {
        assert.ok(chave in player, `${chave} precisa estar declarada no x-data`);
    }
});

test('o callback do IntersectionObserver desliga o próprio observer', () => {
    const criados = [];
    globalThis.IntersectionObserver = class {
        constructor(callback) { this.callback = callback; this.disconnected = false; criados.push(this); }
        observe() {}
        disconnect() { this.disconnected = true; }
    };
    globalThis.ResizeObserver = class { observe() {} disconnect() {} };

    const novo = () => {
        const player = factories.audioPlayer();
        player.$refs = { audio: { addEventListener() {} }, wave: {} };
        player.$el = { dataset: { src: '/a', inbound: '0', messageId: '1' } };
        player.prepare = () => {};
        player.init();

        return player;
    };

    // O `this` do Alpine é um proxy; aqui, para reproduzir o deslize, o último player sobrescreve as chaves do primeiro.
    const primeiro = novo();
    const segundo = novo();
    primeiro.visibility = segundo.visibility;

    criados[0].callback([{ isIntersecting: true }], criados[0]);

    assert.equal(criados[0].disconnected, true);
    assert.equal(criados[1].disconnected, false);
});
