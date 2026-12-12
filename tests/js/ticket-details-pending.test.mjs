import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Sair do Inbox (menu, wire:navigate) com uma abertura esperando resposta não pode deixar a espera no store `openTicket`: ele sobrevive à navegação e o painel do Histórico esmaeceria.
const factories = {};
const initHandlers = [];
const originals = { document: globalThis.document, window: globalThis.window };
const store = { id: 12, confirmed: 3 };

globalThis.document = { addEventListener: (event, handler) => { if (event === 'alpine:init') initHandlers.push(handler); }, documentElement: { classList: { remove: () => {} } } };
globalThis.window = { removeEventListener: () => {}, localStorage: { getItem: () => null }, Alpine: { data: (name, factory) => { factories[name] = factory; }, store: () => store } };

store.set = (id) => { store.id = id; store.confirmed = id; };

await import('../../resources/js/ticket-details.js');
initHandlers.forEach((handler) => handler());

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

for (const [raiz, idDepois] of [['data-open-ticket', null], ['data-history-panel', 12]]) {
    test(`ao sair da tela com ${raiz}, o ticket esperado ${idDepois === null ? 'é esquecido' : 'segue como está'}`, () => {
        const details = factories.ticketDetails();
        details.$el = { hasAttribute: (nome) => nome === raiz };
        store.id = 12;
        store.confirmed = 3;

        details.destroy();

        assert.equal(store.id, idDepois);
    });
}
