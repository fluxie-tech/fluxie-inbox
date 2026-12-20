// Menus da conversa (resources/views/livewire/inbox/transcript.blade.php), um só componente para a conversa inteira: o menu de ações
// da mensagem, a barra de reações e a edição, todos lendo os `data-*` da bolha (`messageTarget`); e, no botão direito, o "Copiar" do
// texto selecionado. Link, imagem, vídeo, arquivo e campo ficam com o menu do navegador. A decisão está em context-menu-rule.js. A
// lógica fica aqui porque o build CSP do Alpine não aceita método dentro do atributo.

import { contextMenuTarget } from './context-menu-rule.js';
import { SWIPE_REPLY_PX, copyText, messageTarget, pointInRects, pointRect, swipeAxis } from './context-menu-helpers.js';
import { placeBar, placeFloaters, placeMenu } from './menu-placement.js';
import { shown } from './shown.js';

const NATIVE = 'input, textarea, [contenteditable], a[href], img, video, audio, [data-document-card]';
const EDITABLE = 'input, textarea, [contenteditable]';

/** Seleção não vazia, toda dentro da raiz da conversa. */
function selectionInside(selection, root) {
    return selection.rangeCount > 0 && !selection.isCollapsed
        && Array.from({ length: selection.rangeCount }, (_, i) => selection.getRangeAt(i)).every((range) => root.contains(range.commonAncestorContainer));
}

/** O clique cai num dos retângulos da seleção (um por linha). */
function pointOnSelection(selection, x, y) {
    return Array.from({ length: selection.rangeCount }, (_, i) => selection.getRangeAt(i)).some((range) => pointInRects(range.getClientRects(), x, y));
}

const FOCUSABLE_ITEM = '[role="menuitem"], [data-testid="quick-react-emoji"]';

/** Primeiro item que aparece na tela: o grupo de emojis, por exemplo, pode estar escondido. */
function firstVisible(container) {
    return Array.from(container.querySelectorAll(FOCUSABLE_ITEM)).find((item) => item.getClientRects().length > 0);
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('conversationContextMenu', () => ({
        // Menu "Copiar" da seleção.
        open: false,
        style: '',
        placed: false,
        text: '',
        // Quem tinha o foco antes de abrir um menu: o Esc devolve o foco a ele.
        returnTo: null,
        // Menu de ações da mensagem. A entrada (`actionsPlaced`) só toca depois de posicionar: antes o menu está escondido.
        actionsOpen: false,
        actionsStyle: '',
        actionsPlaced: false,
        info: false,
        anchor: null,
        // Barra de reações.
        barOpen: false,
        barStyle: '',
        // A bolha em foco nos dois menus, lida do `dataset` dela. Fechar o menu NÃO o limpa: o diálogo do Apagar reclica o item depois.
        target: messageTarget({}),
        // Edição: uma bolha por vez.
        editingId: null,
        editText: '',
        // Aviso (região `aria-live`) na edição aberta.
        editNotice: '',
        // Mensagens com o "Antes:" aberto (o botão "editada ·" da hora).
        beforeOpen: [],
        // Conta as aberturas do menu de ações: a que ficou para trás (outra bolha abriu, ou fechou) não posiciona nem foca.
        openSeq: 0,

        // As ações da bolha moram no Inbox, pai do Transcript. O Alpine resolve `this.$wire` pelo elemento do evento: no Salvar da
        // edição, que fica dentro de um TranscriptPage, seria a página (e o servidor responderia 419). O `init` roda na raiz deste
        // `x-data`, cujo `$wire` é o Transcript.
        init() {
            const transcript = this.$wire;

            this.inbox = () => transcript.$parent;
        },
        // Botões flutuantes de menu e reação: seguem o mouse sobre a bolha (`track`). `hoverRect` é onde a bolha estava no último posicionamento.
        hoverId: null,
        hoverRect: null,
        floatMenu: false,
        // O flutuante do menu cabe na bolha atual (gravado em `place`).
        menuFits: false,
        floatReact: false,
        floatRound: false,
        menuPos: '',
        reactPos: '',
        // A visibilidade mora no estilo: com `x-show` junto do `x-bind:style` (string), o estilo novo apaga o `display:none` do `x-show`.
        get floatMenuStyle() {
            return this.floatMenu ? this.menuPos : `${this.menuPos};display:none`;
        },
        get floatReactStyle() {
            return this.floatReact ? this.reactPos : `${this.reactPos};display:none`;
        },
        quiet: false,

        bubbleOf(id) {
            return this.$root.querySelector(`[data-message-menu="${id}"]`);
        },

        // Devolve o foco à bolha, que existe sempre; os botões dos menus somem ao fechar. Procura pelo id porque o Livewire pode ter
        // trocado o elemento.
        focusBubble(id) {
            this.focusQuiet(this.bubbleOf(id));
        },

        // Foco por código não é do mouse: o `focusin` dele não leva os flutuantes de volta (o `track` o ignora).
        focusQuiet(element) {
            this.quiet = true;
            try {
                element?.focus({ preventScroll: true });
            } finally {
                this.quiet = false;
            }
        },

        // Mouse ou foco sobre uma linha com menu: leva os flutuantes à bolha dela. Com um menu aberto eles ficam onde estão.
        track(event) {
            if (this.quiet || this.actionsOpen || this.barOpen) {
                return;
            }

            const target = event.target;
            const bubble = target.closest('.msg-row')?.querySelector('[data-message-menu]');

            if (target.closest('[data-float]')) {
                return;
            }

            if (!bubble) {
                this.hideFloaters();

                return;
            }

            const id = Number(bubble.dataset.messageMenu);
            // No foco do botão mínimo (já visível) só a reação aparece.
            const focusOnButton = event.type === 'focusin' && target.closest('[data-menu-button]') !== null;

            if (id === this.hoverId) {
                // Escondido enquanto o botão mínimo desta bolha tem o foco; fora dele, só o mouse traz o flutuante de volta.
                const button = bubble.querySelector('[data-menu-button]');

                this.floatMenu = event.type === 'focusin' ? this.floatMenu && !focusOnButton : this.menuFits && !(button && button === document.activeElement);

                return;
            }

            this.hoverId = id;
            this.place(bubble, focusOnButton);
        },

        // Posiciona os flutuantes na bolha; um só `getBoundingClientRect` por posicionamento.
        place(bubble, focusOnButton = false) {
            const rect = bubble.getBoundingClientRect();
            const { menu, react } = placeFloaters({
                bubble: rect,
                out: 'out' in bubble.dataset,
                round: 'overMedia' in bubble.dataset,
                area: this.scrollArea(),
                viewportWidth: window.innerWidth,
            });

            this.hoverRect = { top: rect.top, left: rect.left };
            this.floatRound = 'overMedia' in bubble.dataset;
            this.menuFits = menu.visible;
            this.floatMenu = menu.visible && !focusOnButton;
            this.floatReact = react.visible && 'react' in bubble.dataset;
            this.menuPos = `top:${menu.top}px;left:${menu.left}px;--bubble-bg:${getComputedStyle(bubble).getPropertyValue('--bubble-bg')}`;
            this.reactPos = `top:${react.top}px;left:${react.left}px`;
        },

        // Retângulo da área rolável da conversa (null fora dela).
        scrollArea() {
            return this.$root.closest('.overflow-y-auto')?.getBoundingClientRect() ?? null;
        },

        untrack() {
            if (!this.actionsOpen && !this.barOpen) {
                this.hideFloaters();
            }
        },

        // Zera o `hoverId` também: senão o mouse que volta à mesma bolha (depois da rolagem, do Esc) não a reposiciona.
        hideFloaters() {
            this.floatMenu = false;
            this.floatReact = false;
            this.hoverId = null;
            this.hoverRect = null;
        },

        onClick(event) {
            const button = event.target.closest('[data-menu-button]');
            const float = event.target.closest('[data-float]');

            if (button) {
                this.toggleActions(button.closest('[data-message-menu]'), button);

                return;
            }

            if (!float) {
                return;
            }

            const bubble = this.bubbleOf(this.hoverId);

            if (!bubble) {
                this.hideFloaters();

                return;
            }

            const rect = bubble.getBoundingClientRect();

            // A bolha se deslocou (mensagem nova) sem o mouse mexer: o flutuante está sobre outra. Reposiciona; o segundo clique abre.
            if (rect.top !== this.hoverRect.top || rect.left !== this.hoverRect.left) {
                this.place(bubble);

                return;
            }

            if (float.dataset.float === 'menu') {
                this.toggleActions(bubble, float);
            } else {
                this.toggleBar(bubble, float);
            }
        },

        onContextMenu(event) {
            const bubble = event.target.closest('[data-message-menu]');
            const selection = window.getSelection();

            // Tecla Menu e Shift+F10 também disparam `contextmenu` (sem o botão direito): quem abre é o `onKeydown`; aqui só se
            // impede o menu do navegador por cima, e sem fechar o menu que ele acabou de abrir.
            if (event.button !== 2 && !event.ctrlKey) {
                if (bubble) {
                    event.preventDefault();
                }

                return;
            }

            const decision = contextMenuTarget({
                shift: event.shiftKey,
                nativeTarget: event.target.closest(NATIVE) !== null,
                selectionText: selection.toString(),
                selectionInsideRoot: selectionInside(selection, this.$root),
                pointInSelection: pointOnSelection(selection, event.clientX, event.clientY),
                bubbleHasMenu: bubble !== null,
            });

            // Qualquer botão direito na conversa fecha o que estiver aberto; o escolhido abre em seguida. Com o menu de ações já
            // aberto e a bolha como destino, ele não passa por `actionsOpen=false` (ver `openActions`).
            if (decision === 'bubble') {
                this.closeOthers();
            } else {
                this.closeAll();
            }

            if (decision === 'selection') {
                event.preventDefault();
                this.showAt(event.clientX, event.clientY, selection.toString());
            } else if (decision === 'bubble') {
                event.preventDefault();
                this.openActions(bubble, { x: event.clientX, y: event.clientY });
            }
        },

        // Botão direito fora da conversa também fecha os menus abertos.
        outside(event) {
            if (!this.$root.contains(event.target)) {
                this.closeAll();
            }
        },

        // Tecla Menu ou Shift+F10 numa bolha com menu (ou no botão dela): abre o menu pelo botão, como no clique no chevron.
        onKeydown(event) {
            if (event.key !== 'ContextMenu' && !(event.key === 'F10' && event.shiftKey)) {
                return;
            }

            const bubble = event.target.closest(EDITABLE) ? null : event.target.closest('[data-message-menu]');

            if (bubble) {
                event.preventDefault();
                this.toggleActions(bubble);
            }
        },

        closeAll() {
            if (!this.open && !this.actionsOpen && !this.barOpen && !this.floatMenu && !this.floatReact && this.hoverId === null) return;

            this.closeOthers();
            this.closeActions();
            this.hideFloaters();
        },

        // Tudo menos o menu de ações: o "Copiar" da seleção e a barra de reações.
        closeOthers() {
            this.open = false;
            this.barOpen = false;
        },

        // Na captura da janela e só com algum menu aberto: o Esc fecha tudo e não chega ao alvo nem à fase de bolha (o painel da conversa). Os outros ouvintes de captura na window (respostas rápidas, emoji) também rodam, mas só consomem o que estiver aberto.
        escape(event) {
            if (this.open || this.actionsOpen || this.barOpen) {
                event.stopPropagation();
                this.closeAll();
                this.focusQuiet(this.returnTo);
            }
        },

        toggleActions(bubble, anchor = bubble.querySelector('[data-menu-button]')) {
            if (this.actionsOpen && this.target.id === Number(bubble.dataset.messageMenu)) {
                this.closeActions();
            } else {
                this.openActions(bubble, null, anchor);
            }
        },

        async openActions(bubble, point, anchor = bubble.querySelector('[data-menu-button]')) {
            this.closeOthers();
            const seq = ++this.openSeq;

            // Com o menu já aberto (noutra bolha) ele não passa por `actionsOpen=false`: no build CSP o `x-show` esconde com atraso e o
            // esconder cairia depois do mostrar, deixando o menu invisível e preso. Só volta o chevron antigo e reposiciona escondido.
            if (this.actionsOpen) {
                this.expanded(false);
            }

            this.target = messageTarget(bubble.dataset);
            this.anchor = anchor;
            // O flutuante não recebe foco: o Esc devolve o foco ao botão mínimo da bolha (ou a ela, sem botão).
            this.returnTo = anchor?.dataset?.float ? bubble.querySelector('[data-menu-button]') ?? bubble : document.activeElement;
            this.info = false;
            this.actionsPlaced = false;
            this.actionsStyle = 'top:0;left:0;visibility:hidden';
            // Os itens mostram ou escondem pelo alvo: só depois do tick o tamanho do menu é o certo.
            await this.$nextTick();
            // Fechado (ou outra abertura) antes do tick: abrir agora deixaria o menu aberto e invisível.
            if (seq !== this.openSeq) {
                return;
            }

            this.actionsOpen = true;
            await this.$nextTick();

            const menu = this.$refs.actions;

            await shown(menu);
            // Mede a largura só depois de um quadro: no 1º frame o menu ainda pode estar sem o tamanho final.
            await new Promise((resolve) => requestAnimationFrame(resolve));

            if (seq !== this.openSeq || !this.actionsOpen) {
                return;
            }

            const { top, left, above } = placeMenu({
                button: point ? pointRect(point.x, point.y, menu.offsetWidth) : this.anchor.getBoundingClientRect(),
                menuWidth: menu.offsetWidth,
                menuHeight: menu.offsetHeight,
                area: this.scrollArea(),
                viewportWidth: window.innerWidth,
                viewportHeight: window.innerHeight,
            });

            // A animação cresce do lado do botão (o menu fica alinhado à direita dele) ou do ponto do clique (à direita do ponto).
            this.actionsStyle = `top:${top}px;left:${left}px;transform-origin:${above ? 'bottom' : 'top'} ${point ? 'left' : 'right'}`;
            this.actionsPlaced = true;
            this.expanded(true);
            await this.$nextTick();
            firstVisible(menu)?.focus({ preventScroll: true });
        },

        closeActions() {
            this.openSeq += 1;
            this.actionsOpen = false;
            this.info = false;
            this.actionsPlaced = false;

            this.expanded(false);
        },

        // Só o botão mínimo diz se o menu está aberto: o flutuante é `aria-hidden` e não recebe o atributo.
        expanded(open) {
            if (this.anchor?.dataset?.menuButton !== undefined) {
                this.anchor.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
        },

        // O `.outside` do Alpine roda no document, depois do `onClick` da raiz: sem este guarda ele fecharia o menu que o clique no
        // botão (ou no flutuante) de outra bolha acabou de abrir.
        outsideActions(event) {
            if (!event.target.closest('[data-menu-button], [data-float]')) {
                this.closeActions();
                this.hideIfOutsideRoot(event);
            }
        },

        outsideBar(event) {
            if (!event.target.closest('[data-menu-button], [data-float]')) {
                this.barOpen = false;
                this.hideIfOutsideRoot(event);
            }
        },

        // Menu/barra abertos seguravam os flutuantes (`untrack`); fechados por clique fora da conversa, o mouse já não está numa bolha.
        hideIfOutsideRoot(event) {
            if (!this.$root.contains(event.target)) {
                this.hideFloaters();
            }
        },

        async toggleBar(bubble, button) {
            if (!bubble) {
                return;
            }

            if (this.barOpen && this.target.id === Number(bubble.dataset.messageMenu)) {
                this.barOpen = false;

                return;
            }

            this.closeActions();
            this.target = messageTarget(bubble.dataset);
            this.returnTo = bubble.querySelector('[data-menu-button]') ?? bubble;
            this.barStyle = 'top:0;left:0;visibility:hidden';
            this.barOpen = true;
            await this.$nextTick();

            const bar = this.$refs.bar;

            await shown(bar);

            const { top, left, origin } = placeBar({
                button: button.getBoundingClientRect(),
                barWidth: bar.offsetWidth,
                barHeight: bar.offsetHeight,
                out: this.target.out,
                viewportWidth: window.innerWidth,
            });

            this.barStyle = `top:${top}px;left:${left}px;transform-origin:center ${origin}`;
            await this.$nextTick();
            firstVisible(bar)?.focus({ preventScroll: true });
        },

        // O tempo real pode ter apagado a bolha ou tirado uma permissão (os 15 min do Editar) com o menu aberto: relê o `dataset`
        // antes de cada ação. Sem bolha, fecha tudo.
        fresh() {
            const bubble = this.target.id === null ? null : this.bubbleOf(this.target.id);

            if (!bubble) {
                this.closeAll();

                return false;
            }

            this.target = messageTarget(bubble.dataset);

            return true;
        },

        react(emoji) {
            if (!this.fresh() || !this.target.react) {
                return;
            }

            this.inbox().react(this.target.id, emoji);
            this.barOpen = false;
            this.focusBubble(this.target.id);
        },

        reply() {
            if (this.fresh()) {
                this.inbox().reply(this.target.id);
                this.focusBubble(this.target.id);
            }
        },

        // Deslizar a bolha para a direita responde a ela (toque), como nos apps de mensagem; o menu da bolha continua para quem não desliza.
        swipe: null,

        swipeStart(event) {
            const bubble = event.target.closest?.('[data-message-menu]');

            this.swipe = event.touches?.length === 1 && bubble && !event.target.closest('button, a, audio, video, input, textarea')
                ? { bubble, x: event.touches[0].clientX, y: event.touches[0].clientY, dx: 0, axis: null }
                : null;
        },

        swipeMove(event) {
            const swipe = this.swipe;

            if (swipe === null) {
                return;
            }

            const dx = event.touches[0].clientX - swipe.x;

            swipe.axis ??= swipeAxis(dx, event.touches[0].clientY - swipe.y);

            if (swipe.axis === 'x') {
                swipe.dx = Math.min(Math.max(dx, 0), SWIPE_REPLY_PX * 1.5);
                swipe.bubble.style.translate = `${swipe.dx}px 0`;
            }
        },

        swipeEnd() {
            const swipe = this.swipe;

            this.swipe = null;

            if (swipe === null) {
                return;
            }

            swipe.bubble.style.translate = '';

            if (swipe.dx >= SWIPE_REPLY_PX) {
                this.target = messageTarget(swipe.bubble.dataset);
                this.inbox().reply(this.target.id);
            }
        },

        revoke() {
            if (this.fresh() && this.target.revoke) {
                this.inbox().revoke(this.target.id);
                // O diálogo do Apagar devolve o foco ao item do menu; ao confirmar, o menu já fechou e o foco vai à bolha.
                this.focusBubble(this.target.id);
            }
        },

        copy() {
            if (this.fresh() && this.target.hasText) {
                copyText(this.target.body, { clipboard: navigator.clipboard, legacy: () => {} });
                this.focusBubble(this.target.id);
            }
        },

        // "Adicionar texto às notas": leva o texto ao compositor, no modo nota (resources/js/composer-mode.js).
        noteFrom() {
            if (this.fresh() && this.target.note) {
                this.$dispatch('note-from-message', this.target.body);
                this.focusBubble(this.target.id);
            }
        },

        async startEdit() {
            if (this.fresh() && this.target.edit) {
                this.editingId = this.target.id;
                this.editText = this.target.body;
                this.editNotice = '';

                const id = this.editingId;

                await this.$nextTick();

                const area = this.bubbleOf(id)?.querySelector('textarea');

                if (area) {
                    await shown(area);

                    if (this.editingId === id) {
                        area.focus({ preventScroll: true });
                    }
                }
            }
        },

        // O Apagar cancelado (botão ou Esc): o menu já fechou, então o foco vai à bolha em vez de cair no `body`.
        // Só para o abridor dentro do menu de ações, já fechado (o clique no Cancelar ou o Esc o fecham antes do `close` do diálogo);
        // os outros abridores ficam com o foco nativo do `<dialog>`.
        confirmCancelled(event) {
            if (!this.actionsOpen && event.target.closest('[data-message-actions]')) {
                this.focusBubble(this.target.id);
            }
        },

        isBefore(id) {
            return this.beforeOpen.includes(id);
        },

        toggleBefore(id) {
            this.beforeOpen = this.isBefore(id) ? this.beforeOpen.filter((open) => open !== id) : [...this.beforeOpen, id];
        },

        clearNotice() {
            this.editNotice = '';
        },

        cancelEdit() {
            const id = this.editingId;

            this.editingId = null;
            this.editNotice = '';

            if (id !== null) {
                this.focusBubble(id);
            }
        },

        // Confere a bolha em edição (não o `target`, que é a última tocada nos menus e pode ser outra).
        saveEdit() {
            const bubble = this.editingId === null ? null : this.bubbleOf(this.editingId);

            if (bubble && !messageTarget(bubble.dataset).edit) {
                // Fora do prazo: a edição fica aberta, com o texto, para o atendente copiá-lo.
                this.editNotice = 'O prazo de 15 minutos para editar acabou. Copie o texto se quiser enviá-lo de novo.';

                return;
            }

            if (bubble) {
                this.inbox().editMessage(this.editingId, this.editText);
                this.focusBubble(this.editingId);
            }

            this.editingId = null;
            this.editNotice = '';
        },

        showAt(x, y, text) {
            this.text = text;
            this.returnTo = document.activeElement;
            this.placed = false;
            this.open = true;
            this.style = 'top:0;left:0;visibility:hidden';
            this.$nextTick(async () => {
                const menu = this.$refs.menu;
                await shown(menu);
                const { top, left, above } = placeMenu({
                    button: pointRect(x, y, menu.offsetWidth),
                    menuWidth: menu.offsetWidth,
                    menuHeight: menu.offsetHeight,
                    area: this.scrollArea(),
                    viewportWidth: window.innerWidth,
                    viewportHeight: window.innerHeight,
                });

                this.style = `top:${top}px;left:${left}px;transform-origin:${above ? 'bottom' : 'top'} left`;
                this.placed = true;
                this.$nextTick(() => menu.querySelector('[role="menuitem"]')?.focus({ preventScroll: true }));
            });
        },

        // O texto é o da seleção no momento do clique; o modo antigo copia a seleção que ainda estiver ativa.
        copySelection() {
            copyText(this.text, { clipboard: navigator.clipboard, legacy: () => document.execCommand('copy') });
        },
    }));
});
