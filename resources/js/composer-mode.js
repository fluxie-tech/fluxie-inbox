// Modo do campo de resposta (Responder / Nota privada) e rascunhos (ver resources/views/livewire/inbox/partials/composer.blade.php).
//
// O rascunho de cada modo fica só neste navegador, por usuário e ticket (`localStorage`); trocar de modo guarda o texto do que
// sai e traz o do que entra. O campo é o mesmo (`wire:model="draft"`): o modo só decide se o envio chama `send` ou `saveNote`.
// O "digitando…" ao cliente só vale no modo Responder (ver o `x-on:input` do campo e o evento `composer-mode`).

import { insertAt } from './composer-insert.js';
import { askConfirm } from './confirm-dialog.js';
import { consumeEscape } from './escape-consumer.js';
import { applyMention, filterMentions, mentionAt, mentionQuery, resolveMentions } from './mention-search.js';
import { createQuickReplyCache, filterQuickReplies, quickReplyQuery } from './quick-reply-search.js';
import { isReloadingForVersion } from './reload-marker.js';
import { recordableMime } from './voice-config.js';
import { anchorFor, draftAfterSend, draftTicketId, draftTicketIds, newSendKey, nextSendKey, parseDraft, staleDraftKeys, visibleMax } from './draft-store.js';

// Toque (ponteiro grosso): o Enter quebra a linha e o envio é pelo botão; o teclado do celular não tem Shift+Enter. A mesma regra decide o foco ao abrir.
const isTouch = () => window.matchMedia?.('(pointer: coarse)').matches === true;

// O navegador grava mensagem de voz num formato que vira OGG/Opus: sem isso o microfone não aparece (ver voice-config.js).
const canRecordVoice = () =>
    typeof window.MediaRecorder?.isTypeSupported === 'function' &&
    typeof window.navigator?.mediaDevices?.getUserMedia === 'function' &&
    recordableMime((type) => window.MediaRecorder.isTypeSupported(type)) !== null;

const DRAFT_MAX_AGE_MS = 7 * 24 * 60 * 60 * 1000;

// O último ticket aberto por um `init`: o footer é recriado em tempo real (colega assume ou devolve) e aí o foco não salta.
let lastOpenedTicket = null;
let lastDestroy = { ticketId: null, at: 0 };

document.addEventListener('alpine:init', () => {
    // Uma lista de respostas rápidas por página (os compositores vêm e vão com a conversa); fica velha com o aviso do servidor ou
    // na reconexão do tempo real. Guardas: alguns testes montam `document` e `window` sem `querySelector`, `Echo` e `Livewire`.
    const quickCache = createQuickReplyCache();

    if (document.querySelector?.('meta[name="alert-user"]')?.content) {
        window.Echo?.private('inbox').listen('.quick-replies.changed', () => quickCache.invalidate());
    }

    window.Livewire?.on('realtime-reconnected', () => quickCache.invalidate());

    // Uma vez por carga do Inbox (fica na raiz, existe mesmo sem ticket aberto): apaga os rascunhos com mais de 7 dias e os
    // dos tickets que o servidor diz estarem encerrados. Falha de storage ou de rede não atrapalha nada.
    window.Alpine.data('draftCleanup', ($wire, userId) => ({
        init() {
            try {
                const store = window.localStorage;
                const keys = Array.from({ length: store.length }, (_, i) => store.key(i));
                const entries = keys.map((key) => [key, store.getItem(key)]);
                const stale = staleDraftKeys(entries, userId, Date.now(), DRAFT_MAX_AGE_MS);
                stale.forEach((key) => store.removeItem(key));

                const ids = draftTicketIds(entries.filter(([key]) => !stale.includes(key)), userId).slice(0, 200);

                if (ids.length > 0) {
                    $wire.closedDraftTickets(ids).then((closed) => {
                        keys.filter((key) => closed.includes(draftTicketId(key, userId))).forEach((key) => store.removeItem(key));
                    }).catch(() => {});
                }
            } catch {
                // storage bloqueado: nada a limpar
            }
        },
    }));

    window.Alpine.data('composerMode', ($wire, ticketId, userId, noteOnly = false) => ({
        mode: noteOnly ? 'note' : 'reply',

        // Conversa de outra pessoa: só nota privada (escrever ao cliente exige assumir antes; a barra do compositor tem o botão).
        noteOnly,

        // O campo tem texto não vazio: com ele o mic vira Enviar (ver o form em partials/composer.blade.php).
        filled: false,

        // Caracteres no campo e o limite do servidor (`data-limit` do footer): o contador só aparece perto do limite.
        count: 0,
        limit: 4096,

        canRecord: canRecordVoice(),

        // Menu "+" do compositor no toque: Anexar, Respostas rápidas, Nota privada ou Mensagem e, em nota, Mencionar.
        moreOpen: false,

        // O maior id de mensagem na tela quando começou a escrever (ver `anchorFor`): se um colega ou o celular responder depois,
        // o servidor pergunta antes de enviar. Sem texto, sem âncora.
        anchor: null,

        // O código do envio em curso (`{ key, text }`): a repetição do mesmo texto leva o mesmo código e o servidor não envia em dobro.
        sendKey: null,

        // Lista do @ (só no modo nota): a lista de quem pode ser mencionado vem do servidor uma vez por conversa; `chosen` são
        // os escolhidos na lista, e só os cujo `@Nome` ainda está no texto seguem no envio (o servidor confere de novo).
        people: null,
        chosen: [],
        sending: false,
        mentionItems: [],
        mentionOpen: false,
        mentionActive: 0,
        mentionStatus: '',
        found: null,

        // Respostas rápidas: a lista vem do servidor uma vez por página (`quickCache`) e de novo depois de um aviso; o resto filtra aqui.
        // `quickStatus` é próprio: o `onMention` zera o `mentionStatus` a cada tecla sem `@`.
        quickReplies: null,
        quickToken: 0,
        quickMenuOpen: false,
        quickItems: [],
        quickOpen: false,
        quickActive: 0,
        quickStatus: '',

        get quickList() {
            return this.quickReplies === null ? [] : this.quickReplies;
        },

        // Só depois de carregada: enquanto carrega, o popover não diz "Nenhuma resposta".
        get quickEmpty() {
            return this.quickReplies !== null && this.quickReplies.length === 0;
        },

        // No toque o campo é estreito (cabe ao lado de três botões de 44 px): a dica "só a equipe vê" já está na linha de cima.
        get placeholder() {
            if (this.mode !== 'note') {
                return 'Escreva uma resposta';
            }

            return isTouch() ? 'Nota privada' : 'Nota privada: só a equipe vê';
        },

        get nearLimit() {
            return this.count >= Math.floor(this.limit * 0.9);
        },

        get overLimit() {
            return this.count > this.limit;
        },

        get counter() {
            return `${this.count} / ${this.limit}`;
        },

        get listControls() {
            return this.quickOpen ? 'quick-reply-list' : (this.mode === 'note' ? 'mention-list' : null);
        },

        get quickActiveId() {
            return this.quickOpen ? (this.quickItems[this.quickActive]?.domId ?? null) : null;
        },

        get mentionActiveId() {
            return this.mentionOpen ? (this.mentionItems[this.mentionActive]?.domId ?? null) : null;
        },

        get listActiveId() {
            return this.quickOpen ? this.quickActiveId : this.mentionActiveId;
        },

        // O footer não é trocado no assumir (o bloco do campo é); `field()` parte dele.
        footer: null,

        init() {
            this.footer = this.$el;
            this.limit = Number(this.$el.dataset?.limit) || this.limit;
            this.$nextTick(() => {
                // Só volta ao modo nota quem tem rascunho de nota: sem ele, abre em Responder (ninguém salva nota achando que respondeu).
                const note = this.noteOnly || this.savedMode() === 'note' ? this.load('note') : '';

                if (this.noteOnly || note !== '') {
                    this.mode = 'note';
                    this.set(note, false);
                    this.$dispatch('composer-mode', 'note');
                } else {
                    this.set(this.load('reply'), false);
                }

                this.sync();
                this.reanchor('restore');

                // Conversa aberta pela lista (o card clicado segue focado): o campo recebe o foco, menos de quem digita em outro campo (busca, nota, ficha).
                // Só na primeira vez do ticket: o footer recriado em tempo real não rouba o foco.
                const active = document.activeElement;
                // Destroy do mesmo ticket há instantes = footer recriado (o Livewire troca o nó), não abertura nova.
                const recreated = lastDestroy.ticketId === ticketId && Date.now() - lastDestroy.at < 1000;
                const firstOpen = lastOpenedTicket !== ticketId && !recreated;

                lastOpenedTicket = ticketId;

                // No toque o foco abriria o teclado por cima da conversa: o campo só ganha foco por toque.
                if (firstOpen && !isTouch() && !document.body?.hasAttribute('data-key-nav') && (!active || (!['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName) && !active.isContentEditable))) {
                    this.focusField();
                }
            });
        },

        destroy() {
            lastDestroy = { ticketId, at: Date.now() };
            lastOpenedTicket = null; // fechar o ticket e voltar a ele foca de novo
        },

        modeKey() {
            return `composer-mode:${userId}:${ticketId}`;
        },

        savedMode() {
            try {
                return window.sessionStorage.getItem(this.modeKey()) === 'note' ? 'note' : 'reply';
            } catch {
                return 'reply'; // storage bloqueado: abre em Responder
            }
        },

        key(mode) {
            return `rascunho:${userId}:${ticketId}:${mode}`;
        },

        field() {
            // Não `$root`: no escopo mesclado ele vira um x-data interno, dentro do bloco que o assumir troca (foco ia a um campo morto).
            return this.footer.querySelector('textarea');
        },

        sync() {
            const value = this.field()?.value ?? '';

            this.filled = value.trim() !== '';
            this.count = value.length;
        },

        // Âncora de acordo com o evento; campo vazio solta a âncora.
        reanchor(event) {
            const active = this.filled || ($wire.attachments ?? []).length > 0;

            this.anchor = active ? anchorFor({ anchor: this.anchor, visibleMax: visibleMax(), event }) : null;
        },

        // Anexo entrou ou saiu: o envio é outro, com código novo.
        attachmentsChanged() {
            this.sendKey = null;
            this.reanchor('typing');
        },

        load(mode) {
            try {
                return parseDraft(window.localStorage.getItem(this.key(mode))).text;
            } catch {
                return ''; // storage bloqueado: sem rascunho, o compositor segue
            }
        },

        save(mode, value) {
            try {
                if (value.trim() === '') {
                    window.localStorage.removeItem(this.key(mode));
                } else {
                    window.localStorage.setItem(this.key(mode), JSON.stringify({ text: value, at: Date.now() }));
                }
            } catch {
                // storage bloqueado: o rascunho não persiste
            }

            // O card da Fila mostra o rascunho (card-draft.js).
            window.dispatchEvent?.(new CustomEvent('draft-changed', { detail: ticketId }));
        },

        // Põe o texto no campo e avisa o `wire:model` (evento sintético: não é digitação, não anuncia presença).
        set(value, force = true) {
            const field = this.field();

            if (field === null || (! force && field.value.trim() !== '')) {
                return;
            }

            field.value = value;
            field.dispatchEvent(new Event('input', { bubbles: true }));
            this.sync();
        },

        // Escreve no campo pelo código: evento sintético, rascunho do modo atual e botão; com `caret`, cursor e foco ali.
        write(value, caret = null) {
            const field = this.field();

            if (field === null) {
                return;
            }

            field.value = value;

            if (caret !== null) {
                field.setSelectionRange(caret, caret);
            }

            field.dispatchEvent(new Event('input', { bubbles: true }));
            this.save(this.mode, value);
            this.sync();

            if (caret !== null) {
                field.focus();
            }
        },

        // Emoji e respostas rápidas entram no cursor, sem apagar o que já está escrito; o rascunho do modo atual é guardado.
        insert(text) {
            const field = this.field();

            if (field === null) {
                return;
            }

            const at = insertAt(field.value, field.selectionStart ?? field.value.length, field.selectionEnd ?? field.value.length, text);

            this.write(at.value, at.caret);
            this.reanchor('typing');
        },

        // Digitar no formulário: guarda o rascunho e atualiza se há texto (o mic vira Enviar).
        onInput(event) {
            this.remember(event);
            this.sync();
            this.reanchor('typing');
            this.onMention(event);
            this.onQuickReply(event);
        },

        // Digitou no modo nota: se o cursor está num `@consulta`, abre a lista (digitação de verdade; o texto que o código põe não conta).
        onMention(event) {
            if (!event.isTrusted || event.target.tagName !== 'TEXTAREA') {
                return;
            }

            if (this.mode !== 'note' || mentionQuery(event.target.value, event.target.selectionStart) === null) {
                this.closeMention();

                return;
            }

            if (this.people !== null) {
                this.refreshMention();

                return;
            }

            this.loadPeople().then(() => this.mode === 'note' && this.refreshMention()).catch(() => this.closeMention());
        },

        // Botão "Mencionar" (só em nota): põe um "@" no cursor e abre a lista de colegas; com a lista aberta, fecha. Um "@" colado numa
        // palavra parece e-mail e não abre a lista, então ganha um espaço antes.
        mention() {
            const field = this.field();

            if (this.mode !== 'note' || field === null) {
                return Promise.resolve();
            }

            if (this.mentionOpen) {
                this.closeMention();
                this.focusField();

                return Promise.resolve();
            }

            const from = field.selectionStart ?? field.value.length;
            const glued = from > 0 && !/\s/.test(field.value[from - 1]);
            const at = insertAt(field.value, from, field.selectionEnd ?? from, glued ? ' @' : '@');

            this.write(at.value, at.caret);
            this.reanchor('typing');

            return this.loadPeople().then(() => this.mode === 'note' && this.refreshMention()).catch(() => this.closeMention());
        },

        // A lista de quem pode ser mencionado: uma ida ao servidor por conversa.
        loadPeople() {
            return this.people !== null ? Promise.resolve(this.people) : $wire.mentionable().then((list) => (this.people = list));
        },

        // A lista antiga fica até a nova chegar; resposta de uma chamada anterior à mais recente não a sobrescreve.
        loadQuickReplies() {
            const token = ++this.quickToken;

            return quickCache.get(() => $wire.quickReplyList()).then((list) => (token === this.quickToken ? (this.quickReplies = list) : list));
        },

        toggleQuickMenu() {
            this.quickMenuOpen = !this.quickMenuOpen;

            if (this.quickMenuOpen) {
                this.loadQuickReplies().catch(() => (this.quickMenuOpen = false));
            }
        },

        closeQuickMenu() {
            this.quickMenuOpen = false;
            this.moreOpen = false;
        },

        toggleMore() {
            this.moreOpen = !this.moreOpen;
        },

        // Esc fecha o menu "+" e devolve o foco ao campo.
        closeMoreMenu(event) {
            if (consumeEscape(this.moreOpen, event)) {
                this.moreOpen = false;
                this.$dispatch('composer-focus');
            }
        },

        moreAttach() {
            this.moreOpen = false;
            this.footer.querySelector('input[type="file"]')?.click();
        },

        moreQuick() {
            this.moreOpen = false;
            this.toggleQuickMenu();
        },

        moreMode() {
            this.moreOpen = false;
            this.toggle();
        },

        moreMention() {
            this.moreOpen = false;

            return this.mention();
        },

        // Digitou `/prefixo` (campo inteiro, nos dois modos): abre a lista filtrada aqui. Enviando (Enter antes de a lista chegar), o
        // servidor expande o atalho e a lista não reabre por cima; sem o foco no campo (saiu enquanto carregava), também não abre.
        onQuickReply(event) {
            if (!event.isTrusted || event.target.tagName !== 'TEXTAREA') {
                return;
            }

            if (quickReplyQuery(event.target.value) === null) {
                this.closeQuickList();

                return;
            }

            this.loadQuickReplies().then(() => !this.sending && document.activeElement === event.target && this.refreshQuickList()).catch(() => this.closeQuickList());
        },

        refreshQuickList() {
            const items = filterQuickReplies(this.quickReplies, this.field()?.value ?? '').map((r) => ({ ...r, domId: `quick-reply-${r.id}`, label: `/${r.shortcut}` }));

            this.quickItems = items;
            this.quickOpen = items.length > 0;
            this.quickActive = 0;
            this.quickStatus = this.quickOpen ? `${items.length} ${items.length === 1 ? 'resposta' : 'respostas'}. Use as setas e Enter para escolher.` : '';
        },

        // Escolher, enviar, sair do campo e Esc fecham a lista do `/`.
        closeQuickList(event = null) {
            const was = this.quickOpen;

            this.quickOpen = false;
            this.quickItems = [];
            this.quickStatus = '';

            if (event !== null && was) {
                event.preventDefault();
            }
        },

        // Nunca fecha o popover do botão: o `focusout` do form o fecharia antes do clique no item.
        closeLists() {
            this.closeMention();
            this.closeQuickList();
        },

        // O campo inteiro era `/prefixo`: troca tudo pelo texto, editável; `write()` grava o rascunho.
        pickQuickReply(reply) {
            this.write(reply.body, reply.body.length);
            this.reanchor('typing');
            this.closeQuickList();
        },

        // Com a lista aberta, o cursor andou sem digitar (clique, Home, End, setas laterais): recalcula o trecho ou fecha.
        caretMoved(event) {
            if (this.mentionOpen && (event.type === 'click' || ['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key))) {
                this.refreshMention();
            }
        },

        // Ids da nota: os escolhidos e os `@Nome` do texto que batem com uma pessoa só. Sem a lista carregada, busca; se negar, só os escolhidos.
        noteIds(text) {
            if (!text.includes('@')) {
                return Promise.resolve([]);
            }

            return this.loadPeople().catch(() => this.chosen).then((people) => resolveMentions(text, people, this.chosen));
        },

        refreshMention() {
            const field = this.field();
            const found = field === null ? null : mentionQuery(field.value, field.selectionStart);
            const items = found === null ? [] : filterMentions(this.people, found.query).map((p) => ({ ...p, domId: `mention-${p.id}` }));

            this.found = found;
            this.mentionItems = items;
            this.mentionOpen = items.length > 0;
            this.mentionActive = 0;
            this.mentionStatus = this.mentionOpen ? `${items.length} pessoas. Use as setas e Enter para escolher.` : '';
        },

        closeMention(event = null) {
            const was = this.mentionOpen;

            this.mentionOpen = false;
            this.mentionItems = [];
            this.mentionStatus = '';

            if (event !== null && was) {
                event.preventDefault();
            }
        },

        // Setas só enquanto a lista está aberta (combobox); fechada, a tecla segue seu caminho.
        mentionKey(event) {
            const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];

            if (this.quickOpen && step !== undefined) {
                event.preventDefault();
                this.quickActive = (this.quickActive + step + this.quickItems.length) % this.quickItems.length;

                return;
            }

            if (!this.mentionOpen || step === undefined) {
                return;
            }

            event.preventDefault();
            this.mentionActive = (this.mentionActive + step + this.mentionItems.length) % this.mentionItems.length;
        },

        pickMention(person) {
            const field = this.field();

            const found = field === null || this.found === null ? null : mentionAt(field.value, field.selectionStart, this.found.start);

            if (found === null) {
                this.closeMention();

                return;
            }

            const next = applyMention(field.value, field.selectionStart, found, person);

            this.write(next.value, next.caret);

            if (!this.chosen.some((p) => p.id === person.id)) {
                this.chosen.push({ id: person.id, name: person.name });
            }

            this.closeMention();
        },

        focusField() {
            this.field()?.focus();
        },

        // Enter envia (Shift+Enter quebra a linha; no toque o Enter também quebra); não envia enquanto há arquivo subindo.
        enter(event, uploading) {
            // Com a lista do @ aberta, Enter escolhe a pessoa e não envia a nota.
            if (this.mentionOpen) {
                event.preventDefault();
                this.pickMention(this.mentionItems[this.mentionActive]);

                return;
            }

            // Com a lista do `/` aberta, Enter põe o texto no campo e não envia; o próximo Enter envia.
            if (this.quickOpen) {
                event.preventDefault();
                this.pickQuickReply(this.quickItems[this.quickActive]);

                return;
            }

            if (event.shiftKey || isTouch()) {
                return;
            }

            event.preventDefault();

            if (uploading === 0) {
                this.submit();
            }
        },

        // Esc fecha a lista de respostas rápidas e devolve o foco ao campo.
        closeQuickReplies(event) {
            if (consumeEscape(this.quickMenuOpen, event)) {
                this.quickMenuOpen = false;
                this.$dispatch('composer-focus');
            }
        },

        insertQuickReply(body) {
            this.insert(body);
            this.quickMenuOpen = false;
        },

        remember(event) {
            if (event.isTrusted && event.target.tagName === 'TEXTAREA') {
                this.save(this.mode, event.target.value);
            }
        },

        toggle(to = null) {
            const next = this.noteOnly ? 'note' : (to ?? (this.mode === 'note' ? 'reply' : 'note'));

            if (next === this.mode) {
                return;
            }

            this.save(this.mode, this.field()?.value ?? '');
            this.mode = next;

            try {
                window.sessionStorage.setItem(this.modeKey(), next);
            } catch {
                // storage bloqueado: o modo não volta depois do reload
            }

            this.closeLists();
            this.set(this.load(next));
            this.reanchor('typing'); // trocar de modo mantém a âncora; só a troca de conversa (init) reancora
            this.$dispatch('composer-mode', next);
            this.field()?.focus();
        },

        // Abas Responder/Nota (padrão WAI-ARIA Tabs): com duas abas, setas/Home/End levam à de um lado ou à do outro e o foco vai para a aba, não para o campo.
        tabKeys(event) {
            const to = { ArrowLeft: 'reply', ArrowUp: 'reply', Home: 'reply', ArrowRight: 'note', ArrowDown: 'note', End: 'note' }[event.key];

            if (to === undefined) {
                return;
            }

            event.preventDefault();
            this.toggle(to);
            event.currentTarget.querySelector(`[data-testid="mode-${to}"]`).focus();
        },

        // "Adicionar texto às notas" (menu da bolha): leva o texto da mensagem ao campo, no modo nota e grava o rascunho da nota.
        addToNote(text) {
            this.toggle('note');

            const current = this.field()?.value ?? '';

            this.write(current.trim() === '' ? text : `${current}\n${text}`);
        },

        // O rascunho sai do storage antes do envio: se a resposta do Enviar fizer a página recarregar (versão nova), o texto que já
        // saiu não volta ao campo. Validação recusada ou falha devolvem o texto ao storage.
        submit(confirmed = false) {
            // Enter repetido enquanto a lista de mencionáveis carrega não cria uma segunda nota.
            if (this.sending) {
                return;
            }

            const sent = this.mode;
            const text = this.field()?.value ?? '';

            this.save(sent, '');

            const call = sent === 'note' ? this.noteIds(text).then((ids) => $wire.saveNote(ids)) : this.sendReply(text, confirmed);
            const restore = (failed) => this.save(sent, draftAfterSend(text, $wire.draft ?? '', failed, isReloadingForVersion()));

            this.closeLists();
            this.sending = true;

            call.finally(() => (this.sending = false)).then(() => {
                restore(false);

                if (sent === 'note' && ($wire.draft ?? '') === '') {
                    this.chosen = [];
                    this.$nextTick(() => this.focusField());
                }

                this.$nextTick(() => this.sync());

                if (sent === 'reply') {
                    this.afterSend();

                    if (($wire.draft ?? '') === '') {
                        this.sendKey = null;
                    }
                }
            }).catch(() => restore(true));
        },

        sendReply(text, confirmed) {
            // O código depende do texto e da citação: trocar a citação depois de uma falha é outro envio.
            this.sendKey = nextSendKey(this.sendKey, `${$wire.replyToId ?? ''}:${text}`, newSendKey);

            return $wire.send(this.anchor, confirmed, this.sendKey.key);
        },

        // O servidor não enviou e perguntou (alguém respondeu enquanto escrevia): "Enviar" volta por `submit`, com o mesmo cuidado
        // com o rascunho e o reload; "Cancelar" fecha e o texto fica no campo. Saiu: a âncora acaba.
        afterSend() {
            const question = $wire.confirmSendQuestion;

            if (question) {
                askConfirm(question, 'Enviar').then((ok) => (ok ? this.submit(true) : $wire.dismissSendQuestion()));
            } else if (($wire.draft ?? '') === '' && ($wire.attachments ?? []).length === 0) {
                this.anchor = null;
                // Quem assumiu ao responder ganha um campo novo (a key do Blade muda): `field()` busca no footer e acha o que existe agora.
                this.$nextTick(() => this.focusField());
            }
        },
    }));
});
