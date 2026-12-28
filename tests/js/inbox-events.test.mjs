import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// O Inbox só pede ao servidor os eventos do websocket que mudam a conversa aberta: um pedido do Inbox em voo faz o clique no
// próximo card esperar (o Livewire 4 enfileira as ações de um mesmo componente).
const listeners = {};
const originals = { document: globalThis.document, window: globalThis.window };
const data = {};
const channel = { handlers: {}, listen(name, fn) { this.handlers[name] = fn; return this; }, stopListening(name, fn) { if (this.handlers[name] === fn) delete this.handlers[name]; return this; } };

globalThis.document = { addEventListener: (event, handler) => { listeners[event] = handler; } };
globalThis.window = { Alpine: { data: (name, factory) => { data[name] = factory; } }, Echo: { private: (name) => (name === 'inbox' ? channel : null) } };

await import('../../resources/js/inbox-events.js');
listeners['alpine:init']();

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const mount = (ticketId, contactId) => {
    let refreshes = 0;
    const component = data.inboxEvents();
    component.$wire = { ticketId, $refresh: () => { refreshes++; }, ticketUpdated: () => { refreshes++; } };
    component.$el = { dataset: { contactId: contactId === null ? '' : String(contactId) } };
    component.init();

    return { component, refreshes: () => refreshes };
};

const cenarios = [
    ['ticket aberto atualizado', '.ticket.updated', { ticket_id: 5 }, 5, 9, 1],
    ['id do ticket como texto', '.ticket.updated', { ticket_id: '5' }, 5, 9, 1],
    ['outro ticket', '.ticket.updated', { ticket_id: 6 }, 5, 9, 0],
    ['sem conversa aberta, qualquer ticket relê o resumo', '.ticket.updated', { ticket_id: 6 }, null, null, 1],
    ['sem conversa aberta, id inválido', '.ticket.updated', { ticket_id: 'abc' }, null, null, 0],
    ['contato do ticket aberto', '.contact.updated', { contact_id: 9 }, 5, 9, 1],
    ['contato como texto', '.contact.updated', { contact_id: '9' }, 5, 9, 1],
    ['outro contato', '.contact.updated', { contact_id: 10 }, 5, 9, 0],
    ['sem conversa aberta, contato não relê', '.contact.updated', { contact_id: 9 }, null, null, 0],
];

for (const [nome, evento, payload, ticketId, contactId, esperado] of cenarios) {
    test(`só relê o Inbox com evento da conversa aberta: ${nome}`, () => {
        const { component, refreshes } = mount(ticketId, contactId);

        channel.handlers[evento](payload);
        assert.equal(refreshes(), esperado);

        component.destroy();
        assert.equal(channel.handlers[evento], undefined);
    });
}

test('o ticket aberto passa pela conferência do servidor, que só redesenha se algo mudou', () => {
    const chamadas = [];
    const component = data.inboxEvents();
    component.$wire = { ticketId: 5, $refresh: () => chamadas.push('refresh'), ticketUpdated: () => chamadas.push('ticketUpdated') };
    component.init();

    channel.handlers['.ticket.updated']({ ticket_id: 5 });
    component.$wire.ticketId = null;
    channel.handlers['.ticket.updated']({ ticket_id: 5 });
    component.destroy();

    assert.deepEqual(chamadas, ['ticketUpdated', 'refresh']);
});

test('a Fila não gasta pedido com a mensagem do cliente: o ticket.updated vem em seguida', () => {
    const pedidos = [];
    const component = data.queueEvents();
    component.$wire = { messageArrived: (event) => pedidos.push(event) };
    component.init();

    const saida = { ticket_id: 5, direction: 'out' };
    channel.handlers['.message.created']({ ticket_id: 5, direction: 'in' });
    channel.handlers['.message.created'](saida);
    component.destroy();

    assert.deepEqual(pedidos, [saida]);
    assert.equal(channel.handlers['.message.created'], undefined);
});
