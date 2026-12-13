import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Store `openTicket`: a conversa aberta no navegador (destaque do card da Fila sem redesenhar a lista).
const stores = {};
const listeners = {};
const windowListeners = {};
const originals = { document: globalThis.document, window: globalThis.window };

const transitions = [];
globalThis.document = {
    addEventListener: (event, handler) => { listeners[event] = handler; },
    startViewTransition: (config) => { transitions.push(config); },
};
let narrow = false;
globalThis.window = {
    matchMedia: () => ({ matches: narrow }),
    addEventListener: (event, handler) => { windowListeners[event] = handler; },
    Alpine: {
        nextTick: async () => {},
        store: (name, obj) => {
            if (obj === undefined) return stores[name];
            stores[name] = obj;
            return obj;
        },
    },
};

await import('../../resources/js/open-ticket.js');
listeners['alpine:init']();

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

test('set(5) marca só o 5 como aberto', () => {
    const store = stores.openTicket;

    store.set(5);

    assert.equal(store.is(5), true);
    assert.equal(store.is(6), false);
});

test('set(null) fecha a conversa', () => {
    const store = stores.openTicket;

    store.set(5);
    store.set(null);

    assert.equal(store.is(5), false);
});

const cartao = (visto) => {
    const attrs = {};
    return { attrs, hasAttribute: (n) => n === 'data-seen-on-open' && visto, setAttribute: (n, v) => { attrs[n] = v; } };
};

test('open(id, el) marca o card como lido só se ele tem data-seen-on-open, e sempre abre o ticket', () => {
    const store = stores.openTicket;
    const comSelo = cartao(true);
    const semSelo = cartao(false);

    store.open(7, comSelo);
    assert.equal(store.is(7), true);
    assert.deepEqual(comSelo.attrs, { 'data-read': '' });

    store.open(8, semSelo);
    assert.equal(store.is(8), true);
    assert.deepEqual(semSelo.attrs, {});
});

test('queue-revealed rola a lista até o card, só o necessário, no próximo quadro', () => {
    const rolagens = [];
    const seletores = [];
    const originalRaf = globalThis.requestAnimationFrame;
    globalThis.requestAnimationFrame = (callback) => callback();
    globalThis.document.querySelector = (seletor) => {
        seletores.push(seletor);
        return { scrollIntoView: (opcoes) => rolagens.push(opcoes) };
    };

    windowListeners['queue-revealed']({ detail: { ticketId: 7 } });

    globalThis.requestAnimationFrame = originalRaf;
    assert.deepEqual(seletores, ['[wire\\:key="ticket-7"]']);
    assert.deepEqual(rolagens, [{ block: 'nearest' }]);
});

test('pending: o card clicado espera a confirmação do servidor; confirmar ou a falha (set) encerram a espera', () => {
    const store = stores.openTicket;

    store.set(7);
    assert.equal(store.pending, false);

    store.open(8, cartao(false));
    assert.equal(store.pending, true);

    store.set(8);
    assert.equal(store.pending, false);

    store.open(9, cartao(false));
    store.set(8);
    assert.equal(store.pending, false);

    store.set(null);
    assert.equal(store.pending, false);
});

test('abrir a conversa a partir da Fila no celular troca a tela dentro de uma transição forward; fora disso troca direto', async () => {
    const store = stores.openTicket;
    transitions.length = 0;

    store.set(null);
    store.open(5, cartao(false));
    assert.equal(store.id, 5);
    assert.equal(transitions.length, 0);

    narrow = true;
    store.set(null);
    store.open(6, cartao(false));
    assert.equal(store.id, null);
    assert.deepEqual(transitions[0].types, ['forward']);
    await transitions[0].update();
    assert.equal(store.id, 6);
    assert.equal(store.slid, true);

    narrow = false;
});
