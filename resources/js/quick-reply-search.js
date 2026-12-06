// Lista do `/` do compositor: regra pura, testada com `node --test tests/js`. Mesma forma de atalho de QuickReplyLookup::expandShortcut.
const MAX_ITEMS = 6;

/** O prefixo do atalho quando o campo inteiro é `/prefixo` (letras sem acento, números, - e _), em minúsculas; senão null. */
export function quickReplyQuery(draft) {
    const found = /^\/([a-z0-9_-]*)$/i.exec(draft);

    return found === null ? null : found[1].toLowerCase();
}

/** Até 6 respostas cujo atalho começa com o prefixo (literal, sem o coringa `_` do LIKE), na ordem do servidor (por atalho). */
export function filterQuickReplies(replies, draft) {
    const query = quickReplyQuery(draft);

    return query === null ? [] : replies.filter((r) => r.shortcut.startsWith(query)).slice(0, MAX_ITEMS);
}

/**
 * Uma lista por página: `get(fetch)` busca uma vez e reaproveita a busca em curso; `invalidate()` deixa a lista velha (aviso do
 * servidor ou reconexão). Busca que começou antes do `invalidate` entrega a lista a quem pediu, mas não a guarda como nova.
 */
export function createQuickReplyCache() {
    let list = null;
    let loading = null;
    let generation = 0;

    return {
        get(fetch) {
            if (list !== null) {
                return Promise.resolve(list);
            }

            if (loading !== null) {
                return loading;
            }

            const started = generation;
            const request = fetch()
                .then((result) => {
                    if (started === generation) {
                        list = result;
                    }

                    return result;
                })
                .finally(() => {
                    if (loading === request) {
                        loading = null;
                    }
                });

            return (loading = request);
        },

        invalidate() {
            list = null;
            loading = null;
            generation++;
        },
    };
}
