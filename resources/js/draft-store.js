// Funções puras dos rascunhos do compositor (`localStorage`, chave `rascunho:{userId}:{ticketId}:{modo}`); sem DOM, testáveis no node.

/** Lê o valor guardado: JSON `{text, at}` ou, nos rascunhos antigos, o texto cru (sem data). */
export function parseDraft(raw) {
    if (raw === null || raw === undefined) {
        return { text: '', at: null };
    }

    try {
        const data = JSON.parse(raw);

        if (data !== null && typeof data === 'object' && typeof data.text === 'string') {
            return { text: data.text, at: Number.isFinite(data.at) ? data.at : null };
        }
    } catch {
        // texto cru
    }

    return { text: raw, at: null };
}

const prefix = (userId) => `rascunho:${userId}:`;

/** Chaves do usuário com data mais velha que `maxAgeMs`; o formato antigo, sem data, não vence pela idade. */
export function staleDraftKeys(entries, userId, now, maxAgeMs) {
    return entries
        .filter(([key, raw]) => {
            const { at } = parseDraft(raw);

            return key.startsWith(prefix(userId)) && at !== null && at < now - maxAgeMs;
        })
        .map(([key]) => key);
}

/** Id do ticket da chave de rascunho do usuário, ou `null` (chave de outro usuário ou malformada). */
export function draftTicketId(key, userId) {
    const id = key.startsWith(prefix(userId)) ? Number(key.split(':')[2]) : NaN;

    return Number.isInteger(id) && id > 0 ? id : null;
}

/** Ids de ticket (únicos) das entradas `[chave, valor]` do usuário, do rascunho mais antigo ao mais novo; sem data conta como o mais antigo. */
export function draftTicketIds(entries, userId) {
    const oldest = new Map();

    entries.forEach(([key, raw]) => {
        const id = draftTicketId(key, userId);
        const at = parseDraft(raw).at ?? -Infinity;

        if (id !== null) {
            oldest.set(id, Math.min(oldest.get(id) ?? Infinity, at));
        }
    });

    // sort é estável: empate fica na ordem de entrada
    return [...oldest.keys()].sort((a, b) => (oldest.get(a) < oldest.get(b) ? -1 : Number(oldest.get(a) > oldest.get(b))));
}

/**
 * O que o rascunho guarda depois do envio: o texto de volta se a chamada falhou (rede), senão o que o servidor deixou no campo
 * (vazio = enviou). Cancelada pelo reload por versão (`reloading`): a resposta chegou, o servidor já processou, nada volta.
 */
export function draftAfterSend(sent, serverDraft, failed, reloading = false) {
    if (reloading) {
        return '';
    }

    return failed ? sent : serverDraft;
}

/** O maior id de mensagem que a conversa na tela mostra (`data-newest-message-id` do transcript), ou `null` sem mensagem. */
export function visibleMax(doc = document) {
    const id = Number(doc.querySelector('[data-newest-message-id]')?.dataset.newestMessageId);

    return Number.isInteger(id) && id > 0 ? id : null;
}

/**
 * A âncora do envio: o maior id de mensagem que o atendente tinha na tela quando começou a escrever (ou restaurou/trocou para um
 * rascunho). O servidor pergunta antes de enviar se um colega respondeu depois dela. Continuar digitando mantém a âncora.
 */
export function anchorFor({ anchor, visibleMax, event }) {
    return event === 'typing' && anchor !== null && anchor !== undefined ? anchor : (visibleMax ?? null);
}

/** Um código novo de envio (UUID; sem `crypto.randomUUID`, aleatório + hora): cabe na regra do servidor, `^[A-Za-z0-9-]{1,64}$`. */
export function newSendKey() {
    return globalThis.crypto?.randomUUID?.() ?? `${Math.random().toString(36).slice(2)}${Date.now().toString(36)}`;
}

/** O código do envio: o mesmo enquanto o texto não muda (repetição após falha), novo quando muda. `previous` é `{ key, text }` ou null. */
export function nextSendKey(previous, text, makeKey) {
    return previous?.text === text ? previous : { key: makeKey(), text };
}
