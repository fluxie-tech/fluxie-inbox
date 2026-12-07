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

/** O `@consulta` do cursor, só se ainda começa onde a lista foi aberta (o cursor pode ter andado sem digitar). */
export function mentionAt(text, caret, start) {
    const found = mentionQuery(text, caret);

    return found !== null && found.start === start ? found : null;
}

/**
 * Os ids a enviar com a nota, lendo cada `@Nome` do texto: para N ocorrências do mesmo nome valem os N últimos escolhidos na lista
 * (`chosen`) com esse nome, na ordem em que foram escolhidos, e a k-ésima ocorrência pega o k-ésimo deles. Sem escolhido, vale a
 * pessoa da lista `people` cujo nome bate; nome que bate com mais de uma pessoa e não foi escolhido fica sem id. Em cada `@`
 * vence o nome mais longo ("@Ana Paula" não é "@Ana"). O servidor confere de novo quem pode ser avisado.
 *
 * shortcut: apagar o 2º @Nome depois de escolher os dois mantém o último escolhido, porque chosen só zera no envio (composer-mode.js:553); subir se aparecer troca de homônimo no meio da nota
 */
export function resolveMentions(text, people, chosen) {
    const found = [];

    for (let at = text.indexOf('@'); at !== -1; at = text.indexOf('@', at + 1)) {
        // "fulano@Ana.com" não é menção: o @ abre uma menção só no início ou depois de algo que não é letra nem número.
        if (at > 0 && /[\p{L}\p{N}]/u.test(text[at - 1])) {
            continue;
        }

        const rest = text.slice(at + 1);
        const hits = people.filter((p) => rest.startsWith(p.name) && !/^[\p{L}\p{N}]/u.test(rest.slice(p.name.length, p.name.length + 1)));
        const longest = Math.max(0, ...hits.map((p) => p.name.length));

        found.push(hits.filter((p) => p.name.length === longest));
    }

    const ids = [];
    const seen = new Map();

    for (const best of found) {
        const picked = chosen.filter((c) => best.some((p) => p.id === c.id));
        const asked = found.filter((other) => other.length > 0 && other[0].name === best[0]?.name).length;
        const k = seen.get(best[0]?.name) ?? 0;
        seen.set(best[0]?.name, k + 1);
        const pick = picked.length > 0 ? picked.slice(-asked)[k] : (best.length === 1 ? best[0] : null);

        if (pick !== undefined && pick !== null && !ids.includes(pick.id)) {
            ids.push(pick.id);
        }
    }

    return ids;
}
