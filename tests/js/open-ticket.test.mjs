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
    documentElement: { hasAttribute: () => false, removeAttribute: () => {} }, // decode-talk.js: sem texto escondido, nada decodifica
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

const { skipsTransition } = await import('../../resources/js/open-ticket.js');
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

test('open leva o nome, as iniciais e a foto do card para a espera, e a conversa seguinte sem foto não herda a anterior', () => {
    const store = stores.openTicket;
    const comContato = (nome, iniciais, foto) => ({ ...cartao(false), querySelector: (seletor) => {
        if (seletor.includes('card-name')) return { textContent: ` ${nome} ` };
        if (seletor.endsWith('img')) return foto;
        return seletor.startsWith('.queue-avatar') ? { textContent: iniciais } : null;
    } });

    store.open(7, comContato('Ana Lima', 'AL', { complete: true, naturalWidth: 96, src: '/ana.webp' }));
    assert.deepEqual(store.contact, { name: 'Ana Lima', initials: 'AL', photos: ['/ana.webp'] });

    store.open(8, comContato('Bia Reis', 'BR', null));
    assert.deepEqual(store.contact, { name: 'Bia Reis', initials: 'BR', photos: [] });

    store.open(9, comContato('Caio Sá', 'CS', { complete: true, naturalWidth: 0, src: '/quebrada.webp' }));
    assert.deepEqual(store.contact.photos, []);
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

test('skipsTransition: a resposta perde a transição se o clique já deslizou ou se a tela é larga; sem transição, nada a pular', () => {
    const cenarios = [
        { slid: true, narrow: true, transition: { type: 'forward' }, esperado: true },
        { slid: false, narrow: false, transition: { type: 'forward' }, esperado: true },
        { slid: false, narrow: true, transition: { type: 'backward' }, esperado: false },
        { slid: true, narrow: true, transition: undefined, esperado: false },
        { slid: false, narrow: false, transition: undefined, esperado: false },
    ];

    for (const { esperado, ...entrada } of cenarios) {
        assert.equal(skipsTransition(entrada), esperado, JSON.stringify(entrada));
    }
});

test('erro que chega antes do primeiro quadro: o update tardio não prende a conversa', async () => {
    const store = stores.openTicket;
    transitions.length = 0;
    narrow = true;

    let falha;
    globalThis.window.Livewire = {
        hook: (nome, callback) => callback({ component: { name: 'inbox.inbox', $wire: { ticketId: null } }, fail: (cb) => { falha = cb; } }),
        interceptMessage: () => {},
    };
    listeners['livewire:init']();
    store.set(null);
    store.open(6, cartao(false));
    falha(); // o erro chegou antes do primeiro quadro
    await transitions[0].update();
    delete globalThis.window.Livewire;

    assert.equal(store.id, null);
    assert.equal(store.pending, false);

    narrow = false;
});

test('celular: abrir leva o foco ao título da conversa e voltar o leva ao card de onde veio; no desktop o foco não se mexe', async () => {
    const store = stores.openTicket;
    const focados = [];
    // Sem a coluna que decodifica (decode-talk.js), que aqui não tem o que animar.
    globalThis.document.querySelector = (seletor) => (seletor === '[data-decode]' ? null : { focus: () => focados.push(seletor) });
    const cenarios = [
        { narrow: true, passos: ['abre', 'volta'], esperado: ['[data-testid="header-title"]', '[wire\\:key="ticket-5"]'] },
        { narrow: false, passos: ['abre', 'volta'], esperado: [] },
        { narrow: true, passos: ['carga'], esperado: [] },
    ];

    for (const { narrow: estreito, passos, esperado } of cenarios) {
        narrow = estreito;
        focados.length = 0;
        store.set(null);
        transitions.length = 0;

        for (const passo of passos) {
            if (passo === 'abre') { store.open(5, cartao(false)); if (transitions.length) await transitions[0].update(); store.set(5); }
            if (passo === 'volta') store.set(null);
            if (passo === 'carga') store.set(5);
            await new Promise((resolve) => setTimeout(resolve, 0));
        }

        assert.deepEqual(focados, esperado, JSON.stringify({ estreito, passos }));
    }

    narrow = false;
    delete globalThis.document.querySelector;
});
