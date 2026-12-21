// "Ir para o fim" da conversa (inbox.blade.php): a lista é `flex-col-reverse`, então o fim é scrollTop 0 e subir dá valores
// negativos. Longe do fim (mais de meia tela), aparece o botão; mensagem do cliente que chega enquanto isso entra no contador.

// Longe do fim: mais de meia altura visível acima dele.
export const isAway = (scrollTop, clientHeight) => Math.abs(scrollTop) > clientHeight / 2;

// Das mensagens do cliente na tela, quantas chegaram depois da última vista (`baseline`, o maior id quando a pessoa saiu do fim).
export const freshCount = (ids, baseline) => ids.filter((id) => id > baseline).length;

export const maxId = (ids) => ids.reduce((max, id) => Math.max(max, id), 0);

// A primeira das `count` mensagens do cliente não lidas ao abrir (o selo do card), ou null quando não há ou elas não estão todas na tela.
export const firstUnreadId = (ids, count) => (count > 0 && ids.length >= count ? ids[ids.length - count] : null);

// Marca "Novas mensagens" sobre a primeira não lida: uma folha adotada (CSSOM, aceita pela CSP), que sobrevive ao morph do Livewire.
const marker = typeof CSSStyleSheet === 'undefined' ? null : new CSSStyleSheet();

const markUnread = (id) => {
    if (marker === null) {
        return;
    }

    if (!document.adoptedStyleSheets.includes(marker)) {
        document.adoptedStyleSheets = [...document.adoptedStyleSheets, marker];
    }

    marker.replaceSync(id === null ? '' : `#message-${id} { position: relative; margin-top: 2.25rem; }
#message-${id}::before { content: "Novas mensagens"; position: absolute; inset-inline: 0; top: -1.75rem; width: max-content; margin-inline: auto; padding: .125rem .625rem; border-radius: 9999px; background: var(--color-accent-soft); color: var(--color-accent-content); font-size: var(--text-xs); font-weight: 600; }`);
};

const inboundIds = (root) =>
    Array.from(root.querySelectorAll('.msg-row:not(.msg-row--out)[id^="message-"]'), (row) => Number(row.id.slice(8))).filter(Number.isFinite);

if (typeof document !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('talkScroll', () => ({
            away: false,
            fresh: 0,
            baseline: 0,
            observer: null,
            // Não lidas ao abrir esta conversa pelo card (store `openTicket`): a marca entra quando as mensagens chegam à tela.
            unread: 0,

            init() {
                this.takeUnread();
                this.observer = new MutationObserver((changes) => {
                    // Outra conversa (`data-ticket` mudou): começa do fim, sem contador.
                    if (changes.some((change) => change.type === 'attributes')) {
                        this.reset();

                        return;
                    }

                    if (this.away) {
                        this.fresh = freshCount(inboundIds(this.$refs.talk), this.baseline);
                    }

                    this.placeUnread();
                });
                this.observer.observe(this.$el, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-ticket'] });
            },

            destroy() {
                this.observer?.disconnect();
            },

            reset() {
                this.away = false;
                this.fresh = 0;
                markUnread(null);
                this.takeUnread();
            },

            takeUnread() {
                const store = window.Alpine.store('openTicket');
                const ticket = Number(this.$el.dataset.ticket);

                this.unread = store?.unread?.id === ticket ? store.unread.count : 0;
                // Usada uma vez: reabrir a mesma conversa pelo sino ou pela busca não marca "Novas mensagens" de novo.
                if (this.unread > 0) store.unread = null;
                this.placeUnread();
            },

            placeUnread() {
                const id = this.unread > 0 ? firstUnreadId(inboundIds(this.$refs.talk), this.unread) : null;

                if (id !== null) {
                    this.unread = 0;
                    markUnread(id);
                }
            },

            onScroll() {
                const talk = this.$refs.talk;
                const away = isAway(talk.scrollTop, talk.clientHeight);

                if (away && !this.away) {
                    this.baseline = maxId(inboundIds(talk));
                }

                if (!away) {
                    this.fresh = 0;
                }

                this.away = away;
            },

            toEnd() {
                const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

                this.$refs.talk.scrollTo({ top: 0, behavior: smooth ? 'smooth' : 'auto' });
            },

            get label() {
                return this.fresh > 0 ? `Ir para o fim: ${this.fresh} ${this.fresh === 1 ? 'mensagem nova' : 'mensagens novas'}` : 'Ir para o fim da conversa';
            },

            get hasFresh() {
                return this.fresh > 0;
            },
        }));
    });
}
