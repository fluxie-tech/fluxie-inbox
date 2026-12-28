// Eventos do websocket que mudam o cabeçalho e o compositor do Inbox: só o do ticket aberto vira pedido ao servidor. No Livewire 4 uma
// ação espera a anterior do mesmo componente terminar, então um pedido do Inbox por evento de QUALQUER ticket fazia o clique no
// próximo card esperar (medido na produção: +0,3 a 0,5 s por pedido em voo). A Fila também só pede o que a redesenharia: a mensagem do
// cliente vem sempre seguida do `ticket.updated`, que ela ouve no servidor.

const id = (value) => {
    const n = Number(value);

    return Number.isInteger(n) && n > 0 ? n : null;
};

/** Componente que ouve o canal `inbox` enquanto está na tela; `handlersFor` recebe o próprio componente. */
const inboxListener = (handlersFor) => () => ({
    channel: null,
    handlers: {},

    init() {
        this.channel = window.Echo?.private('inbox') ?? null;
        this.handlers = handlersFor(this);

        for (const [name, handler] of Object.entries(this.handlers)) this.channel?.listen(name, handler);
    },

    // Só estes ouvintes: o canal `inbox` é compartilhado com a Fila e a presença do cliente.
    destroy() {
        for (const [name, handler] of Object.entries(this.handlers)) this.channel?.stopListening(name, handler);
    },
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('inboxEvents', inboxListener((component) => ({
        '.ticket.updated': (event) => {
            const ticket = id(event?.ticket_id);
            const open = id(component.$wire.ticketId);

            if (ticket === null) return;

            // Sem conversa aberta o resumo do dia usa as contagens: qualquer ticket relê.
            if (open === null) component.$wire.$refresh();
            else if (ticket === open) component.$wire.ticketUpdated();
        },
        // O nome do contato só aparece no cabeçalho do ticket aberto.
        '.contact.updated': (event) => {
            const contact = id(event?.contact_id);

            if (contact !== null && contact === id(component.$el.dataset.contactId)) component.$wire.$refresh();
        },
    })));

    window.Alpine.data('queueEvents', inboxListener((component) => ({
        '.message.created': (event) => {
            if (event?.direction !== 'in') component.$wire.messageArrived(event);
        },
    })));
});
