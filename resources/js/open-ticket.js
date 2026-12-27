// A conversa aberta, no navegador: destaca o card da Fila (`aria-current`) sem redesenhar a lista (resources/views/livewire/inbox/queue-card.blade.php).
// O card a muda no clique (antes da resposta do servidor) e a raiz do Inbox a acerta pelo servidor (resources/js/ticket-details.js).

import { decodeTalk, holdTalk, prepareDecode } from './decode-talk.js';

const isNarrow = () => window.matchMedia?.('(max-width: 63.999rem)').matches === true;

/** A resposta do servidor perde a transição: se o clique já deslizou (cortaria o slide) ou se a tela é larga (nada desliza, a captura só congela). */
export function skipsTransition({ slid, narrow, transition }) {
    return Boolean(transition) && (slid || ! narrow);
}

/** Nome, iniciais e foto que o card já mostra; foto que falhou ou ainda não carregou fica de fora (as iniciais bastam). */
export function contactOf(card) {
    const text = (selector) => card.querySelector?.(selector)?.textContent.trim() ?? '';
    const photo = card.querySelector?.('.queue-avatar img');

    return {
        name: text('[data-testid="card-name"], [data-testid="closed-card-name"]'),
        initials: text('.queue-avatar > span'),
        photos: photo?.complete && photo.naturalWidth > 0 ? [photo.src] : [],
    };
}

// Depois da morph (o x-effect que chama `set` roda antes de ela terminar): um turno depois o elemento já está no lugar.
const focusAfter = (selector) => setTimeout(() => document.querySelector?.(selector)?.focus({ preventScroll: true }), 0);

document.addEventListener('alpine:init', () => {
    window.Alpine.store('openTicket', {
        id: null,
        // O que o servidor confirmou (`set`): o card clicado (`id`) à frente dele é uma abertura esperando resposta.
        confirmed: null,

        // O clique já fez a troca deslizar (`open`): a resposta do servidor não pode abrir outra transição por cima e cortá-la.
        slid: false,

        // O card clicado cuja troca dentro da transição ainda não rodou.
        opening: null,

        // De quem é a conversa clicada, para a espera mostrar o nome e a foto antes da resposta (resources/views/components/conversation-skeleton.blade.php).
        // `photos` é uma lista (vazia ou de um) para a imagem ser refeita a cada troca: trocar só o `src` deixaria a foto da pessoa anterior até a nova carregar.
        contact: { name: '', initials: '', photos: [] },

        // `{ id, count }` das não lidas do card clicado, para a marca "Novas mensagens".
        unread: null,

        is(id) {
            return this.id === id;
        },

        set(id) {
            const opened = id !== null && (this.id === id || this.opening === id) && this.confirmed !== id;
            // Um `set` de outro id (o x-effect roda no clique) não encerra a abertura; só a confirmação dela ou a falha (`restore`).
            if (this.opening === id) this.opening = null;
            const closed = id === null && this.confirmed !== null;
            const before = this.confirmed;

            this.id = id;
            this.confirmed = id;

            // Um turno depois, como o foco: as mensagens já estão no lugar.
            if (opened) setTimeout(decodeTalk, 0);

            // Celular: a troca de tela tira de cena o que tinha o foco (o card, o botão Voltar); sem isto ele cai no body.
            if (isNarrow() && (opened || closed)) focusAfter(opened ? '[data-testid="header-title"]' : `[wire\\:key="ticket-${before}"]`);
        },

        // Clicou num card e o servidor ainda não respondeu: a conversa mostra o estado de espera (resources/views/livewire/inbox/inbox.blade.php).
        get pending() {
            return this.id !== null && this.id !== this.confirmed;
        },

        // O selo de não lidas some no clique; o próximo redesenho da Fila apaga o atributo.
        open(id, el) {
            this.contact = contactOf(el);
            prepareDecode();
            // Abaixo de `lg` o clique troca a Fila pela conversa (esqueleto) na hora: a troca cai dentro da transição, que a faz entrar da direita.
            if (this.id === null && isNarrow() && document.startViewTransition) {
                // O update roda no primeiro quadro, às vezes depois da resposta: se `set` (confirmação ou erro) já veio, `opening` caiu e ele não põe o id de volta.
                this.opening = id;
                const update = async () => { if (this.opening === id) this.id = id; await window.Alpine.nextTick(); };
                try { document.startViewTransition({ update, types: ['forward'] }); this.slid = true; } catch { this.id = id; }
            } else {
                this.id = id;
            }
            if (el.hasAttribute('data-seen-on-open')) el.setAttribute('data-read', '');
            // Quantas o atendente ainda não tinha lido (o selo do card): a conversa marca "Novas mensagens" na primeira (talk-scroll.js).
            const count = Number(el.querySelector?.('[data-count-to]')?.dataset.countTo);
            this.unread = el.hasAttribute('data-seen-on-open') && Number.isInteger(count) ? { id, count } : null;
        },
    });
});

// A abertura pelo servidor falhou (403 num ticket que o usuário não vê, rede): o card clicado já foi destacado, então o destaque volta
// ao ticket que segue aberto no Inbox. O `fail` também dispara se a requisição for cancelada (cliques rápidos em dois cards): o destaque
// pode voltar por um instante e o `x-effect` da Fila o corrige.
const restore = (component) => {
    window.Alpine.store('openTicket').slid = false;
    window.Alpine.store('openTicket').opening = null;
    window.Alpine.store('openTicket').set(component.$wire.ticketId ?? null);
};

const hookCommit = () => {
    window.Livewire.hook('commit', ({ component, fail }) => {
        if (component.name !== 'inbox.inbox') return;

        fail(() => restore(component));
    });

    // Antes do morph: a resposta do clique que já deslizou não abre outra transição por cima (cortaria o slide).
    window.Livewire.interceptMessage(({ message, onSuccess, onFailure, onFinish }) => {
        if (message.component.name !== 'inbox.inbox') return;

        const store = window.Alpine.store('openTicket');
        // A marca é do clique: só a mensagem que leva o `select` a consome (um `refresh` que chegue antes não).
        const select = message.getActions().some((action) => action.name === 'select');

        onSuccess(({ payload }) => {
            if (skipsTransition({ slid: select && store.slid, narrow: isNarrow(), transition: payload.effects.transition })) payload.effects.transition = { skip: true };
            // Só numa abertura à espera: um `select` da conversa que já está na tela não troca nada, e o texto ficaria escondido à toa.
            if (select && store.pending) holdTalk();
        });
        // O `fail` do hook acima não cobre falha de rede: sem isto o esqueleto fica preso e o "Tentar de novo" não acerta o store.
        onFailure(() => restore(message.component));
        onFinish(() => { if (select) store.slid = false; });
    });
};
window.Livewire ? hookCommit() : document.addEventListener('livewire:init', hookCommit, { once: true });

// Depois de Assumir, o card troca de seção: a Fila se redesenha (`queue-reveal`) e avisa (`queue-revealed`); aí a lista rola até ele
// (só o necessário) para o atendente não perdê-lo de vista.
window.addEventListener('queue-revealed', (event) => {
    requestAnimationFrame(() => document.querySelector(`[wire\\:key="ticket-${event.detail.ticketId}"]`)?.scrollIntoView({ block: 'nearest' }));
});
