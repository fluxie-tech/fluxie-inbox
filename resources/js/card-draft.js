// Rascunho no card da Fila (queue-card.blade.php): o texto que o compositor guardou no navegador para a conversa
// (`rascunho:<pessoa>:<ticket>:reply`, ver composer-mode.js) aparece no lugar da prévia. O compositor avisa `draft-changed` ao guardar.

import { parseDraft } from './draft-store.js';

// O texto do rascunho de resposta numa linha só, ou '' sem rascunho.
export const draftLine = (raw) => parseDraft(raw).text.replace(/\s+/g, ' ').trim();

if (typeof document !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('cardDraft', (userId, ticketId) => ({
            draft: '',

            init() {
                this.refresh(ticketId);
            },

            refresh(changed) {
                if (changed !== ticketId) {
                    return;
                }

                try {
                    this.draft = draftLine(window.localStorage.getItem(`rascunho:${userId}:${ticketId}:reply`));
                } catch {
                    this.draft = ''; // storage bloqueado: sem rascunho à vista
                }
            },

            get hasDraft() {
                return this.draft !== '';
            },
        }));
    });
}
