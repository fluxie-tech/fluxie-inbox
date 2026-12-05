// A conversa aberta, no navegador: destaca o card da Fila (`aria-current`) sem redesenhar a lista (resources/views/livewire/inbox/queue-card.blade.php).
// O card a muda no clique (antes da resposta do servidor) e a raiz do Inbox a acerta pelo servidor (resources/js/ticket-details.js).

document.addEventListener('alpine:init', () => {
    window.Alpine.store('openTicket', {
        id: null,

        is(id) {
            return this.id === id;
        },

        set(id) {
            this.id = id;
        },
    });
});

// O servidor recusou o clique (ticket que o usuário não vê): devolve o destaque ao ticket que segue aberto.
if (typeof window !== 'undefined') window.addEventListener('open-ticket-sync', (event) => window.Alpine.store('openTicket').set(event.detail.id));
