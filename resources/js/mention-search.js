// Lista do @ no campo de nota: regras puras (sem DOM) para dar para testar com `node --test tests/js`.
// O servidor é quem decide quem pode ser mencionado (App\Services\Inbox\NoteMentions); aqui só se busca e se insere.

const MAX_ITEMS = 6;
const QUERY_MAX = 40;

const plain = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

/** O `@consulta` logo antes do cursor (no início do texto ou depois de espaço), ou null. */
export function mentionQuery(text, caret) {
    const found = /(^|\s)@([^@\n]*)$/.exec(text.slice(0, caret));

    if (found === null || found[2].length > QUERY_MAX) {
        return null;
    }

    return { start: found.index + found[1].length, query: found[2] };
}

/** Quem combina com a consulta: o nome que começa com ela vem antes do que só a contém. */
export function filterMentions(people, query) {
    const wanted = plain(query);
    const starts = people.filter((p) => plain(p.name).startsWith(wanted));
    const contains = people.filter((p) => !starts.includes(p) && plain(p.name).includes(wanted));

    return [...starts, ...contains].slice(0, MAX_ITEMS);
}

/** Troca o `@consulta` por `@Nome ` e devolve o texto novo e a posição do cursor. */
export function applyMention(text, caret, found, person) {
    const insert = `@${person.name} `;

    return { value: text.slice(0, found.start) + insert + text.slice(caret), caret: found.start + insert.length };
}

/** Os ids escolhidos cujo `@Nome` ainda está no texto (apagar o `@Nome` desfaz a menção), sem repetir. */
export function idsStillMentioned(text, chosen) {
    const ids = chosen.filter((p) => mentions(text, p.name)).map((p) => p.id);

    return [...new Set(ids)];
}

// `@Nome` seguido de algo que não seja letra ou número (`@João` não vale para `@JoãoPedro`).
function mentions(text, name) {
    const token = `@${name}`;

    for (let at = text.indexOf(token); at !== -1; at = text.indexOf(token, at + 1)) {
        if (!/^[\p{L}\p{N}]/u.test(text.slice(at + token.length, at + token.length + 1))) {
            return true;
        }
    }

    return false;
}
