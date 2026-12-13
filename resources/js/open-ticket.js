// A conversa aberta, no navegador: destaca o card da Fila (`aria-current`) sem redesenhar a lista (resources/views/livewire/inbox/queue-card.blade.php).
// O card a muda no clique (antes da resposta do servidor) e a raiz do Inbox a acerta pelo servidor (resources/js/ticket-details.js).

document.addEventListener('alpine:init', () => {
    window.Alpine.store('openTicket', {
        id: null,
        // O que o servidor confirmou (`set`): o card clicado (`id`) à frente dele é uma abertura esperando resposta.
        confirmed: null,

        // O clique já fez a troca deslizar (`open`): a resposta do servidor não pode abrir outra transição por cima e cortá-la.
        slid: false,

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
            // Abaixo de `lg` o clique troca a Fila pela conversa (esqueleto) na hora: a troca cai dentro da transição, que a faz entrar da direita.
            if (this.id === null && window.matchMedia('(max-width: 63.999rem)').matches && document.startViewTransition) {
                const update = async () => { this.id = id; await window.Alpine.nextTick(); };
                try { document.startViewTransition({ update, types: ['forward'] }); this.slid = true; } catch { update(); }
            } else {
                this.id = id;
            }
            if (el.hasAttribute('data-seen-on-open')) el.setAttribute('data-read', '');
        },
    });
});

// A abertura pelo servidor falhou (403 num ticket que o usuário não vê, rede): o card clicado já foi destacado, então o destaque volta
// ao ticket que segue aberto no Inbox. O `fail` também dispara se a requisição for cancelada (cliques rápidos em dois cards): o destaque
// pode voltar por um instante e o `x-effect` da Fila o corrige.
const hookCommit = () => {
    window.Livewire.hook('commit', ({ component, fail }) => {
        if (component.name !== 'inbox.inbox') return;

        fail(() => {
            window.Alpine.store('openTicket').slid = false;
            window.Alpine.store('openTicket').set(component.$wire.ticketId ?? null);
        });
    });

    // Antes do morph: a resposta do clique que já deslizou não abre outra transição por cima (cortaria o slide).
    window.Livewire.interceptMessage(({ message, onSuccess }) => {
        if (message.component.name !== 'inbox.inbox') return;

        onSuccess(({ payload }) => {
            const store = window.Alpine.store('openTicket');
            if (store.slid && payload.effects.transition) payload.effects.transition = { skip: true };
            store.slid = false;
        });
    });
};
window.Livewire ? hookCommit() : document.addEventListener('livewire:init', hookCommit, { once: true });

// Depois de Assumir, o card troca de seção: a Fila se redesenha (`queue-reveal`) e avisa (`queue-revealed`); aí a lista rola até ele
// (só o necessário) para o atendente não perdê-lo de vista.
window.addEventListener('queue-revealed', (event) => {
    requestAnimationFrame(() => document.querySelector(`[wire\\:key="ticket-${event.detail.ticketId}"]`)?.scrollIntoView({ block: 'nearest' }));
});
