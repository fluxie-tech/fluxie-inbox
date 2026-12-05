import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// A conversa aberta no navegador: o Inbox a põe no store `openTicket`; a Fila a lê para se esconder e a devolve ao servidor sem requisição.
const factories = {};
const stores = {};
const initHandlers = [];
const windowListeners = {};
const seeded = [];

const originals = { document: globalThis.document, window: globalThis.window };

globalThis.document = { addEventListener: (event, handler) => { if (event === 'alpine:init') initHandlers.push(handler); } };
globalThis.window = {
    localStorage: { getItem: () => null },
    addEventListener: (event, handler) => { windowListeners[event] = handler; },
    Alpine: {
        store: (name, obj) => {
            if (obj === undefined) return stores[name];
            stores[name] = obj;
            return obj;
        },
        data: (name, factory) => { factories[name] = factory; },
    },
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

test('o sync do Inbox põe o ticket do servidor no store, e null sem ticket', () => {
    const root = factories.ticketDetails();

    root.$wire = { ticketId: 9 };
    root.syncOpenTicket();
    assert.equal(stores.openTicket.id, 9);

    root.$wire = { ticketId: null };
    root.syncOpenTicket();
    assert.equal(stores.openTicket.id, null);
});

test('o init da Fila semeia a presença e solta o atributo do servidor que a escondia no celular', () => {
    const { root, removed } = queue();

    root.init();

    assert.deepEqual(removed, ['data-hide-below-lg']);
    assert.deepEqual(seeded.at(-1), [{ 5: 'digitando' }, 9]);
});

test('open-ticket-sync devolve ao store o ticket que o servidor manteve aberto', () => {
    stores.openTicket.set(99);

    windowListeners['open-ticket-sync']({ detail: { id: 3 } });
    assert.equal(stores.openTicket.id, 3);

    windowListeners['open-ticket-sync']({ detail: { id: null } });
    assert.equal(stores.openTicket.id, null);
});
