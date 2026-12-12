// A conversa aberta, no navegador: destaca o card da Fila (`aria-current`) sem redesenhar a lista (resources/views/livewire/inbox/queue-card.blade.php).
// O card a muda no clique (antes da resposta do servidor) e a raiz do Inbox a acerta pelo servidor (resources/js/ticket-details.js).

document.addEventListener('alpine:init', () => {
    window.Alpine.store('openTicket', {
        id: null,
        // O que o servidor confirmou (`set`): o card clicado (`id`) à frente dele é uma abertura esperando resposta.
        confirmed: null,

        is(id) {
            return this.id === id;
        },

        set(id) {
            this.id = id;
            this.confirmed = id;
        },

        // Clicou num card e o servidor ainda não respondeu: a conversa mostra o estado de espera (resources/views/livewire/inbox/inbox.blade.php).
        get pending() {
            return this.id !== null && this.id !== this.confirmed;
        },

        // O selo de não lidas some no clique; o próximo redesenho da Fila apaga o atributo.
        open(id, el) {
            this.id = id;
            if (el.hasAttribute('data-seen-on-open')) el.setAttribute('data-read', '');
        },
    });
});

// A abertura pelo servidor falhou (403 num ticket que o usuário não vê, rede): o card clicado já foi destacado, então o destaque volta
// ao ticket que segue aberto no Inbox. O `fail` também dispara se a requisição for cancelada (cliques rápidos em dois cards): o destaque
// pode voltar por um instante e o `x-effect` da Fila o corrige.
const hookCommit = () => window.Livewire.hook('commit', ({ component, fail }) => {
    if (component.name === 'inbox.inbox') fail(() => window.Alpine.store('openTicket').set(component.$wire.ticketId ?? null));
});
window.Livewire ? hookCommit() : document.addEventListener('livewire:init', hookCommit, { once: true });

// Depois de Assumir, o card troca de seção: a Fila se redesenha (`queue-reveal`) e avisa (`queue-revealed`); aí a lista rola até ele
// (só o necessário) para o atendente não perdê-lo de vista.
window.addEventListener('queue-revealed', (event) => {
    requestAnimationFrame(() => document.querySelector(`[wire\\:key="ticket-${event.detail.ticketId}"]`)?.scrollIntoView({ block: 'nearest' }));
});
