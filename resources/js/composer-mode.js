// Modo do campo de resposta (Responder / Nota privada) e rascunhos (ver resources/views/livewire/inbox/inbox.blade.php).
//
// O rascunho de cada modo fica só neste navegador, por usuário e ticket (`localStorage`); trocar de modo guarda o texto do que
// sai e traz o do que entra. O campo é o mesmo (`wire:model="draft"`): o modo só decide se o envio chama `send` ou `saveNote`.
// O "digitando…" ao cliente só vale no modo Responder (ver o `x-on:input` do campo e o evento `composer-mode`).

import { insertAt } from './composer-insert.js';
import { askConfirm } from './confirm-dialog.js';
import { consumeEscape } from './escape-consumer.js';
import { isReloadingForVersion } from './reload-marker.js';
import { anchorFor, draftAfterSend, draftTicketId, draftTicketIds, parseDraft, staleDraftKeys, visibleMax } from './draft-store.js';

const DRAFT_MAX_AGE_MS = 7 * 24 * 60 * 60 * 1000;

document.addEventListener('alpine:init', () => {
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

    window.Alpine.data('composerMode', ($wire, ticketId, userId) => ({
        mode: 'reply',

        // O campo tem texto não vazio: com ele o mic vira Enviar (ver o form em inbox.blade.php).
        filled: false,

        // O maior id de mensagem na tela quando começou a escrever (ver `anchorFor`): se um colega ou o celular responder depois,
        // o servidor pergunta antes de enviar. Sem texto, sem âncora.
        anchor: null,

        init() {
            this.$nextTick(() => {
                this.set(this.load('reply'), false);
                this.sync();
                this.reanchor('restore');
            });
        },

        key(mode) {
            return `rascunho:${userId}:${ticketId}:${mode}`;
        },

        field() {
            return this.$root.querySelector('textarea');
        },

        sync() {
            this.filled = (this.field()?.value ?? '').trim() !== '';
        },

        // Âncora de acordo com o evento; campo vazio solta a âncora.
        reanchor(event) {
            const active = this.filled || ($wire.attachments ?? []).length > 0;

            this.anchor = active ? anchorFor({ anchor: this.anchor, visibleMax: visibleMax(), event }) : null;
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

        // Emoji e respostas rápidas entram no cursor, sem apagar o que já está escrito; o rascunho do modo atual é guardado.
        insert(text) {
            const field = this.field();

            if (field === null) {
                return;
            }

            const at = insertAt(field.value, field.selectionStart ?? field.value.length, field.selectionEnd ?? field.value.length, text);

            field.value = at.value;
            field.setSelectionRange(at.caret, at.caret);
            field.dispatchEvent(new Event('input', { bubbles: true }));
            this.save(this.mode, at.value);
            this.sync();
            this.reanchor('typing');
            field.focus();
        },

        // Digitar no formulário: guarda o rascunho e atualiza se há texto (o mic vira Enviar).
        onInput(event) {
            this.remember(event);
            this.sync();
            this.reanchor('typing');
        },

        focusField() {
            this.field()?.focus();
        },

        // Enter envia (Shift+Enter quebra a linha); não envia enquanto há arquivo subindo.
        enter(event, uploading) {
            if (event.shiftKey) {
                return;
            }

            event.preventDefault();

            if (uploading === 0) {
                this.submit();
            }
        },

        // Esc fecha a lista de respostas rápidas e devolve o foco ao campo.
        closeQuickReplies(event) {
            if (consumeEscape($wire.showQuickReplies === true, event)) {
                $wire.set('showQuickReplies', false);
                this.$dispatch('composer-focus');
            }
        },

        insertQuickReply(body) {
            this.insert(body);
            $wire.set('showQuickReplies', false);
        },

        remember(event) {
            if (event.isTrusted && event.target.tagName === 'TEXTAREA') {
                this.save(this.mode, event.target.value);
            }
        },

        toggle(to = null) {
            const next = to ?? (this.mode === 'note' ? 'reply' : 'note');

            if (next === this.mode) {
                return;
            }

            this.save(this.mode, this.field()?.value ?? '');
            this.mode = next;
            this.set(this.load(next));
            this.reanchor('typing'); // trocar de modo mantém a âncora; só a troca de conversa (init) reancora
            this.$dispatch('composer-mode', next);
            this.field()?.focus();
        },

        // "Adicionar texto às notas" (menu da bolha): leva o texto da mensagem ao campo, no modo nota, sem gravar.
        addToNote(text) {
            this.toggle('note');

            const current = this.field()?.value ?? '';

            this.set(current.trim() === '' ? text : `${current}\n${text}`);
            this.save('note', this.field()?.value ?? '');
        },

        // O rascunho sai do storage antes do envio: se a resposta do Enviar fizer a página recarregar (versão nova), o texto que já
        // saiu não volta ao campo. Validação recusada ou falha devolvem o texto ao storage.
        submit(confirmed = false) {
            const sent = this.mode;
            const text = this.field()?.value ?? '';

            this.save(sent, '');

            const call = sent === 'note' ? $wire.saveNote() : $wire.send(this.anchor, confirmed);
            const restore = (failed) => this.save(sent, draftAfterSend(text, $wire.draft ?? '', failed, isReloadingForVersion()));

            call.then(() => {
                restore(false);
                this.$nextTick(() => this.sync());

                if (sent === 'reply') {
                    this.afterSend();
                }
            }).catch(() => restore(true));
        },

        // O servidor não enviou e perguntou (alguém respondeu enquanto escrevia): "Enviar" volta por `submit`, com o mesmo cuidado
        // com o rascunho e o reload; "Cancelar" fecha e o texto fica no campo. Saiu: a âncora acaba.
        afterSend() {
            const question = $wire.confirmSendQuestion;

            if (question) {
                askConfirm(question, 'Enviar').then((ok) => (ok ? this.submit(true) : $wire.dismissSendQuestion()));
            } else if (($wire.draft ?? '') === '' && ($wire.attachments ?? []).length === 0) {
                this.anchor = null;
            }
        },
    }));
});
