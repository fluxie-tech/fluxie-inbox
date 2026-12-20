// "Ir para o fim" da conversa (inbox.blade.php): a lista é `flex-col-reverse`, então o fim é scrollTop 0 e subir dá valores
// negativos. Longe do fim (mais de meia tela), aparece o botão; mensagem do cliente que chega enquanto isso entra no contador.

// Longe do fim: mais de meia altura visível acima dele.
export const isAway = (scrollTop, clientHeight) => Math.abs(scrollTop) > clientHeight / 2;

// Das mensagens do cliente na tela, quantas chegaram depois da última vista (`baseline`, o maior id quando a pessoa saiu do fim).
export const freshCount = (ids, baseline) => ids.filter((id) => id > baseline).length;

export const maxId = (ids) => ids.reduce((max, id) => Math.max(max, id), 0);

const inboundIds = (root) =>
    Array.from(root.querySelectorAll('.msg-row:not(.msg-row--out)[id^="message-"]'), (row) => Number(row.id.slice(8))).filter(Number.isFinite);

if (typeof document !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('talkScroll', () => ({
            away: false,
            fresh: 0,
            baseline: 0,
            observer: null,

            init() {
                this.observer = new MutationObserver((changes) => {
                    // Outra conversa (`data-ticket` mudou): começa do fim, sem contador.
                    if (changes.some((change) => change.type === 'attributes')) {
                        this.reset();

                        return;
                    }

                    if (this.away) {
                        this.fresh = freshCount(inboundIds(this.$refs.talk), this.baseline);
                    }
                });
                this.observer.observe(this.$el, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-ticket'] });
            },

            destroy() {
                this.observer?.disconnect();
            },

            reset() {
                this.away = false;
                this.fresh = 0;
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
