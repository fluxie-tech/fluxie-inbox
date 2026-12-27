import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// A conversa aberta no navegador: o Inbox a põe no store `openTicket`; a Fila a lê para se esconder e a devolve ao servidor sem requisição.
const factories = {};
const stores = {};
const initHandlers = [];
const commitHooks = [];
const seeded = [];
const observers = [];

const originals = { document: globalThis.document, window: globalThis.window, MutationObserver: globalThis.MutationObserver };

globalThis.document = { addEventListener: (event, handler) => { if (event === 'alpine:init') initHandlers.push(handler); } };
globalThis.window = {
    addEventListener: () => {},
    localStorage: { getItem: () => null },
    Livewire: { hook: (name, callback) => { if (name === 'commit') commitHooks.push(callback); }, interceptMessage: () => {} },
    Alpine: {
        store: (name, obj) => {
            if (obj === undefined) return stores[name];
            stores[name] = obj;
            return obj;
        },
        data: (name, factory) => { factories[name] = factory; },
    },
};
globalThis.MutationObserver = class {
    constructor(callback) { this.callback = callback; this.disconnects = 0; this.options = null; observers.push(this); }
    observe(target, options) { this.target = target; this.options = options; }
    disconnect() { this.disconnects += 1; }
};
stores.clientPresence = { seed: (...args) => seeded.push(args) };

await import('../../resources/js/open-ticket.js');
await import('../../resources/js/ticket-details.js');
initHandlers.forEach((handler) => handler());

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const queue = () => {
    const sets = [];
    const removed = [];
    const root = factories.queuePresence();

    root.$el = {
        dataset: { clientPresence: '{"5":"digitando"}', presenceTtl: '9' },
        removeAttribute: (name) => removed.push(name),
    };
    root.$wire = { $set: (...args) => sets.push(args) };

    return { root, sets, removed };
};

test('o sync da Fila conta o ticket aberto ao servidor sem requisição', () => {
    const { root, sets } = queue();

    stores.openTicket.set(42);
    root.syncOpenTicket();

    assert.deepEqual(sets, [['openTicketId', 42, false]]);
});

test('hiddenWhenOpen esconde a Fila abaixo de lg só com conversa aberta', () => {
    const { root } = queue();

    stores.openTicket.set(null);
    assert.equal(root.hiddenWhenOpen, '');

    stores.openTicket.set(7);
    assert.equal(root.hiddenWhenOpen, 'hidden lg:flex');
});

test('o sync do Inbox põe o ticket do servidor no store, fora do efeito, e null sem ticket', async () => {
    stores.openTicket.set(null);
    const root = factories.ticketDetails();

    root.$wire = { ticketId: 9 };
    root.syncOpenTicket();
    assert.equal(stores.openTicket.id, null);
    await Promise.resolve();
    assert.equal(stores.openTicket.id, 9);

    root.$wire = { ticketId: null };
    root.syncOpenTicket();
    await Promise.resolve();
    assert.equal(stores.openTicket.id, null);
});

test('o init da Fila semeia a presença e solta o atributo do servidor que a escondia no celular', () => {
    const { root, removed } = queue();

    root.init();

    assert.deepEqual(removed, ['data-hide-below-lg']);
    assert.deepEqual(seeded.at(-1), [{ 5: 'digitando' }, 9]);
});

test('abertura que falha devolve ao store o ticket do servidor, só no componente inbox.inbox', () => {
    const commit = (name, ticketId) => {
        const failCallbacks = [];
        commitHooks[0]({ component: { name, $wire: { ticketId } }, fail: (callback) => failCallbacks.push(callback) });
        return () => failCallbacks.forEach((callback) => callback());
    };

    stores.openTicket.set(99);
    commit('inbox.queue', 3)();
    assert.equal(stores.openTicket.id, 99);

    commit('inbox.inbox', 3)();
    assert.equal(stores.openTicket.id, 3);

    commit('inbox.inbox', undefined)();
    assert.equal(stores.openTicket.id, null);
});

test('o atributo da presença mudando num redesenho semeia de novo, e o destroy desliga o observer', () => {
    const { root } = queue();

    root.init();
    const observer = observers.at(-1);
    assert.deepEqual(observer.options, { attributes: true, attributeFilter: ['data-client-presence'] });

    root.$el.dataset.clientPresence = '{"9":"gravando"}';
    observer.callback();
    assert.deepEqual(seeded.at(-1), [{ 9: 'gravando' }, 9]);

    root.destroy();
    assert.equal(observer.disconnects, 1);
});
