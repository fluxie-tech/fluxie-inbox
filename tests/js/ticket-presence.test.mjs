import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Presença da conversa: ao sair da tela, `ticketViewers.destroy` avisa que saiu e solta o canal.
const factories = {};
const stores = {};
const listeners = {};

const originals = {
    document: globalThis.document,
    window: globalThis.window,
    sessionStorage: globalThis.sessionStorage,
};

globalThis.document = {
    addEventListener: (event, handler) => { listeners[event] = handler; },
    querySelector: (selector) => (selector === 'meta[name="alert-user"]' ? { content: '7' } : null),
};
globalThis.window = {
    addEventListener: (event, handler) => { listeners[event] = handler; },
    Alpine: {
        store: (name, obj) => {
            if (obj === undefined) return stores[name];
            stores[name] = obj;
            return obj;
        },
        data: (name, factory) => { factories[name] = factory; },
    },
};
globalThis.sessionStorage = { getItem: () => null, setItem() {} };

await import('../../resources/js/ticket-presence.js');
listeners['alpine:init']();

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

test('ticketViewers.destroy avisa que saiu e solta o canal', () => {
    const store = stores.ticketPresence;
    const calls = { notViewing: [], unwatch: [] };

    store.notViewing = (ticketId) => calls.notViewing.push(ticketId);
    store.unwatch = (ticketId) => calls.unwatch.push(ticketId);

    const viewers = factories.ticketViewers(5);

    assert.doesNotThrow(() => viewers.destroy());
    assert.deepEqual(calls.notViewing, [5]);
    assert.deepEqual(calls.unwatch, [5]);
});

test('unwatch sai só do canal de presença, sem derrubar o private-ticket', () => {
    const left = [];
    const chain = new Proxy({}, { get: () => () => chain });
    listeners['alpine:init'](); // loja nova: o teste anterior trocou métodos da primeira
    const store = stores.ticketPresence;

    globalThis.window.Echo = {
        join: () => chain,
        leave: (nome) => left.push(`leave:${nome}`),
        leaveChannel: (nome) => left.push(`leaveChannel:${nome}`),
    };

    store.watch(7);
    store.unwatch(7);
    delete globalThis.window.Echo;

    assert.deepEqual(left, ['leaveChannel:presence-ticket.7']);
});

test('ticketChannel.destroy solta só o private-ticket, depois de um tique', async () => {
    const calls = [];

    globalThis.window.Echo = {
        leave: (nome) => calls.push(`leave:${nome}`),
        leaveChannel: (nome) => calls.push(`leaveChannel:${nome}`),
    };

    const channel = factories.ticketChannel(5);

    channel.init();
    channel.destroy();
    assert.deepEqual(calls, []);

    await new Promise((resolve) => setTimeout(resolve, 0));
    delete globalThis.window.Echo;

    assert.deepEqual(calls, ['leaveChannel:private-ticket.5']);
});
