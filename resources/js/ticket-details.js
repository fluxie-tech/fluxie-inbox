// Painel de detalhes do ticket (Inbox e Histórico): aberto ou recolhido, lembrado neste navegador (`localStorage`), e a "folha" do
// celular. No Inbox também semeia o estado de "digitando…" do cliente que o servidor guardou (resources/js/client-presence.js).
// Fica aqui, e não num `x-data` inline, porque o build CSP do Alpine não aceita método dentro do atributo.

import { consumeOwnEscape } from './escape-consumer.js';
import { bindInboxHistory, syncInboxHistory, unbindInboxHistory } from './inbox-history.js';

const KEY = 'ticketDetailsOpen';

// O ticket que o painel do Histórico mostrou por último: ao fechar, o foco volta à linha dele (Esc, Fechar, véu ou voltar do navegador).
let lastTicket = null;
const focusRow = (id) => requestAnimationFrame(() => document.querySelector(`[wire\\:key="history-${id}"] button`)?.focus());

const remembered = () => { try { return window.localStorage.getItem(KEY); } catch { return null; } };

document.addEventListener('alpine:init', () => {
    window.Alpine.data('ticketDetails', () => ({
        details: remembered() !== '0',
        sheet: false,

        // Painel do Histórico (`data-history-panel`): de `lg` para cima a transcrição é um painel modal; abaixo disso é a tela cheia de sempre.
        wide: false,

        // Tocou em Transferir ou Encerrar na folha: ela fecha e, quando a folha da ação fechar, o foco volta à conversa (o botão tocado ficou escondido).
        actionPending: false,

        // Clicou numa conversa e o servidor ainda não respondeu (store `openTicket`): a coluna esmaece e o esqueleto aparece (app.css).
        get pending() {
            return window.Alpine.store('openTicket').pending;
        },

        get pendingAttr() {
            return this.pending ? 'true' : null;
        },

        // O texto da região `role="status"` da coluna (sempre no DOM): o leitor de tela só o anuncia enquanto a conversa carrega.
        get pendingText() {
            return this.pending ? 'Carregando a conversa…' : '';
        },

        // Abaixo de `lg` a Fila já saiu e a coluna está `hidden` até o ticket chegar: o esqueleto a mostra.
        get pendingClass() {
            return this.pending ? 'max-lg:flex!' : '';
        },

        // Busca Ctrl+K ou confirmação (<dialog> modal) aberta por cima: o trap da folha brigaria com o foco do diálogo e o Tab não andaria.
        modal: false,

        init() {
            const presence = this.$el.dataset.clientPresence;

            // Folha aberta: a página por trás não rola (a classe só vale abaixo de `lg`, em app.css).
            this.$watch('sheet', (open) => {
                document.documentElement.classList.toggle('sheet-open', open);
                syncInboxHistory('sheet');
            });

            if (this.$el.hasAttribute('data-history-panel')) {
                const query = window.matchMedia('(min-width: 64rem)');
                this.wide = query.matches;
                query.addEventListener('change', (event) => { this.wide = event.matches; });

                // O voltar do navegador fecha a folha de detalhes e depois o painel (ou a conversa em tela cheia, abaixo de `lg`).
                bindInboxHistory({
                    wide: true,
                    param: 'ticketId',
                    ui: () => ({ ticketId: this.$wire.ticketId ?? null, sheet: this.sheet }),
                    closeSheet: () => { this.sheet = false; this.$nextTick(() => this.focusTrigger()); },
                    openSheet: () => { this.sheet = true; },
                    deselect: () => this.$wire.$set('ticketId', null),
                    select: (id) => this.$wire.select(id),
                    focusQueue: focusRow,
                });
            }

            // Só o Inbox (o Histórico também usa a folha): o voltar do sistema fecha a folha, depois a conversa (resources/js/inbox-history.js).
            if (this.$el.hasAttribute('data-open-ticket')) {
                bindInboxHistory({
                    ui: () => ({ ticketId: this.$wire.ticketId ?? null, sheet: this.sheet }),
                    closeSheet: () => { this.sheet = false; this.$nextTick(() => this.focusTrigger()); },
                    openSheet: () => { this.sheet = true; },
                    deselect: () => this.$wire.deselect(),
                    select: (id) => this.$wire.select(id),
                    // A Fila só reaparece (abaixo de `lg`) no quadro seguinte ao servidor fechar a conversa.
                    focusQueue: (id) => requestAnimationFrame(() => requestAnimationFrame(() => {
                        const cards = [...document.querySelectorAll('.queue-card')].filter((card) => card.offsetParent !== null);
                        (cards.find((card) => card.getAttribute('wire:key') === `ticket-${id}`) ?? cards[0])?.focus();
                    })),
                });
            }

            if (presence !== undefined) {
                window.Alpine.store('clientPresence').seed(JSON.parse(presence), Number(this.$el.dataset.presenceTtl));
            }
        },

        destroy() {
            document.documentElement.classList.remove('sheet-open');
            unbindInboxHistory();

            // O store sobrevive ao `wire:navigate`: uma abertura sem resposta ficaria em espera na tela seguinte (o painel do Histórico esmaeceria).
            if (this.$el.hasAttribute('data-open-ticket')) window.Alpine.store('openTicket').set(null);
        },

        // O ticket aberto é do servidor (`x-effect` da raiz do Inbox): o store `openTicket` destaca o card da Fila sem redesenhá-la.
        syncOpenTicket() {
            const id = this.$wire.ticketId ?? null;

            // Fora do efeito: ler o store ou a folha aqui faria a raiz reagir ao clique no card e desfazer a espera antes da resposta.
            queueMicrotask(() => {
                window.Alpine.store('openTicket').set(id);
                syncInboxHistory('ticket');
            });
        },

        // O ticket aberto do Histórico é do servidor (`x-effect` da raiz): o histórico do navegador acompanha.
        syncPanel() {
            const id = this.$wire.ticketId ?? null;

            if (id !== null) {
                lastTicket = id;
            } else if (lastTicket !== null) {
                if (this.wide) focusRow(lastTicket);
                lastTicket = null;
            }

            queueMicrotask(() => syncInboxHistory('ticket'));
        },

        // Painel aberto: o foco fica preso nele (a folha de detalhes, por dentro, tem a sua armadilha); Ctrl+K e confirmações ficam por cima.
        get panelTrapped() {
            return this.wide && !this.modal;
        },

        // Esc fecha o painel; a folha de detalhes e os diálogos por dentro consomem o Esc antes.
        closePanel(event) {
            if (this.wide && consumeOwnEscape(true, event)) {
                this.$wire.$set('ticketId', null);
            }
        },

        // Papel e nome só valem com o painel (`lg`): abaixo disso o invólucro some (`display: contents`) e a tela cheia não é diálogo.
        get panelRole() {
            return this.wide ? 'dialog' : null;
        },

        get panelModalAttr() {
            return this.wide ? 'true' : null;
        },

        get panelLabel() {
            return this.wide ? 'history-panel-title' : null;
        },

        get trapped() {
            return this.sheet && !this.modal;
        },

        // O `close` do <dialog> não borbulha: chega pela captura da janela.
        modalClosed() {
            this.modal = document.querySelector('dialog[open]') !== null;
            if (this.actionPending && !this.modal) {
                this.actionPending = false;
                this.focusTrigger();
            }
        },

        actionOpened() {
            this.actionPending = true;
            this.sheet = false;
        },

        // Atendimento anterior: a folha abre na hora por cima dos detalhes; `modal` baixa o foco preso deles (o `modal-open` do app faz o mesmo para os outros diálogos).
        // Um método, e não duas instruções no atributo: o parser CSP recusa o `;`.
        openPrevious() {
            this.modal = true;
            this.$dispatch('modal-show', { name: 'previous-ticket' });
        },

        // O gatilho visível da folha na conversa (Detalhes, o nome ou o ⋮); o `x-trap` só devolve o foco quando o Esc fecha a folha.
        focusTrigger() {
            [...document.querySelectorAll('[aria-controls="ticket-details"]')].find((el) => el.offsetParent !== null)?.focus();
        },

        // Folha aberta por cima da conversa: Esc fecha só ela (o `x-trap` devolve o foco ao botão Detalhes).
        closeSheet(event) {
            if (consumeOwnEscape(this.sheet, event)) {
                this.sheet = false;
            }
        },

        toggle() {
            this.details = !this.details;
            try {
                window.localStorage.setItem(KEY, this.details ? '1' : '0');
            } catch {
                // storage bloqueado: vale só nesta página
            }
        },
    }));

    // Raiz da Fila: semeia o "digitando…" dos cards, esconde a lista abaixo de `lg` com conversa aberta e conta ao servidor qual é (sem requisição).
    window.Alpine.data('queuePresence', () => ({
        observer: null,

        init() {
            // O servidor esconde a Fila abaixo de `lg` até aqui (`data-hide-below-lg`); daí em diante manda o `x-bind:class`.
            this.$el.removeAttribute('data-hide-below-lg');
            this.seed();

            // Cartão que entra num redesenho do Livewire com o cliente digitando traz o estado no atributo: semeia de novo.
            this.observer = new MutationObserver(() => this.seed());
            this.observer.observe(this.$el, { attributes: true, attributeFilter: ['data-client-presence'] });
        },

        destroy() {
            this.observer?.disconnect();
        },

        seed() {
            window.Alpine.store('clientPresence').seed(JSON.parse(this.$el.dataset.clientPresence), Number(this.$el.dataset.presenceTtl));
        },

        get hiddenWhenOpen() {
            return window.Alpine.store('openTicket').id === null ? '' : 'hidden lg:flex';
        },

        syncOpenTicket() {
            this.$wire.$set('openTicketId', window.Alpine.store('openTicket').id, false);
        },
    }));

    // Miniatura que a mídia expirou: some em vez de mostrar o ícone de imagem quebrada.
    window.Alpine.data('brokenImage', () => ({
        hide() {
            this.$el.style.display = 'none';
        },
    }));
});
