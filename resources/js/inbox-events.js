// Eventos do websocket que mudam o cabeçalho e o compositor do Inbox: só o do ticket aberto vira pedido ao servidor. No Livewire 4 uma
// ação espera a anterior do mesmo componente terminar, então um pedido do Inbox por evento de QUALQUER ticket fazia o clique no
// próximo card esperar (medido na produção: +0,3 a 0,5 s por pedido em voo). A Fila e os demais ouvem o mesmo canal por conta própria.

const id = (value) => {
    const n = Number(value);

    return Number.isInteger(n) && n > 0 ? n : null;
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('inboxEvents', () => ({
        channel: null,
        handlers: {},

        init() {
            this.channel = window.Echo?.private('inbox') ?? null;
            this.handlers = {
                // Sem conversa aberta o resumo do dia usa as contagens: qualquer ticket relê.
                '.ticket.updated': (event) => {
                    const ticket = id(event?.ticket_id);
                    const open = id(this.$wire.ticketId);

                    if (ticket !== null && (open === null || ticket === open)) this.$wire.$refresh();
                },
                // O nome do contato só aparece no cabeçalho do ticket aberto.
                '.contact.updated': (event) => {
                    const contact = id(event?.contact_id);

                    if (contact !== null && contact === id(this.$el.dataset.contactId)) this.$wire.$refresh();
                },
            };

            for (const [name, handler] of Object.entries(this.handlers)) this.channel?.listen(name, handler);
        },

        // Só estes ouvintes: o canal `inbox` é compartilhado com a Fila e a presença do cliente.
        destroy() {
            for (const [name, handler] of Object.entries(this.handlers)) this.channel?.stopListening(name, handler);
        },
    }));
});
