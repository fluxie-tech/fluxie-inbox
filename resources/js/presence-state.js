// Estado de presença da conversa (quem está vendo, quem está digitando). Lógica pura: sem DOM, sem window, `now` em ms por argumento.

export const VIEWING_HEARTBEAT_MS = 15000;
export const VIEWING_TTL_MS = 45000;
export const TYPING_TTL_MS = 8000;
export const RECONNECT_JITTER_MS = 10000;
// Intervalo mínimo entre dois `request` (pedido de avisos) enviados ou respondidos.
export const REQUEST_MIN_MS = 15000;

export function createPresence(rawSelfId) {
    // Ids chegam como número (membros) ou string (metadata.user_id do whisper): tudo vira número.
    const selfId = Number(rawSelfId);
    const people = new Map(); // id -> {id, name, initials}
    const seen = new Map(); // id -> Map(tabId -> último "vendo")
    const typers = new Map(); // id -> {recording, at}
    let isKnown = false;

    const freshest = (id) => Math.max(-Infinity, ...(seen.get(id)?.values() ?? []));
    const colleagues = () => [...seen.keys()].filter((id) => id !== selfId);
    // Poda o que venceu: aba sem aviso dentro do TTL, usuário sem aba e quem digita há mais que o TTL.
    const prune = (now) => {
        for (const [id, tabs] of seen) {
            for (const [tab, at] of tabs) if (now - at >= VIEWING_TTL_MS) tabs.delete(tab);
            if (tabs.size === 0) seen.delete(id);
        }
        for (const [id, t] of typers) if (now - t.at >= TYPING_TTL_MS) typers.delete(id);
    };

    return {
        members(list) {
            people.clear();
            list.forEach((m) => people.set(Number(m.id), { ...m, id: Number(m.id) }));
            isKnown = true;
        },
        join(member) {
            people.set(Number(member.id), { ...member, id: Number(member.id) });
        },
        leave(rawId) {
            const userId = Number(rawId);
            people.delete(userId);
            seen.delete(userId);
            typers.delete(userId);
        },
        viewing(rawId, tabId, now) {
            const userId = Number(rawId);
            if (!seen.has(userId)) seen.set(userId, new Map());
            seen.get(userId).set(tabId, now);
        },
        left(rawId, tabId) {
            seen.get(Number(rawId))?.delete(tabId);
        },
        typing(rawId, on, recording, now) {
            const userId = Number(rawId);
            if (on) typers.set(userId, { recording: !!recording, at: now });
            else typers.delete(userId);
        },
        viewers(now) {
            return colleagues()
                .filter((id) => people.has(id) && now - freshest(id) < VIEWING_TTL_MS)
                .map((id) => people.get(id))
                .sort((a, b) => a.name.localeCompare(b.name, 'pt-BR'));
        },
        typist(now) {
            for (const [id, t] of typers) {
                if (id !== selfId && people.has(id) && now - t.at < TYPING_TTL_MS) {
                    return { name: people.get(id).name, recording: t.recording };
                }
            }

            return null;
        },
        // Texto que só muda quando `viewers(now)` ou `typist(now)` mudam: o relógio só redesenha com isso.
        signature(now) {
            prune(now);
            const t = this.typist(now);

            return `${this.viewers(now).map((v) => `${v.id}:${v.name}`).join(',')}|${t ? `${t.name}:${t.recording}` : ''}`;
        },
        // Aba oculta tem timer limitado a 1/min: perto de expirar, pede-se (`request`) a quem está vendo que se anuncie de novo, e responde na hora.
        needsRequest(now) {
            return colleagues().filter((id) => people.has(id)).some((id) => {
                const age = now - freshest(id);

                return age > 2 * VIEWING_HEARTBEAT_MS && age < VIEWING_TTL_MS;
            });
        },
        known: () => isKnown,
    };
}

export function initialsBadge(viewers, max = 3) {
    return { shown: viewers.slice(0, max), extra: Math.max(0, viewers.length - max) };
}

/** Estado de quem está na lista da Equipe: no canal `team` e sem uso há 10 min (o servidor sabe) é ausente; fora do canal, offline. */
export function memberState(online, away) {
    if (!online) return 'offline';

    return away ? 'away' : 'online';
}

/** Cartão "Online agora": entre as pessoas da lista, quem está no canal e em uso (online) e quem está no canal e parado (away). */
export function countMemberStates(ids, onlineIds, awayIds) {
    const count = { online: 0, away: 0 };

    for (const id of ids) {
        const state = memberState(onlineIds.includes(id), awayIds.includes(id));

        if (state !== 'offline') count[state]++;
    }

    return count;
}

export const firstName = (name) => String(name ?? '').trim().split(/\s+/)[0];

export function typingLabel(typist) {
    if (!typist) return '';

    return `${firstName(typist.name) || 'Alguém'} ${typist.recording ? 'está gravando áudio…' : 'está digitando…'}`;
}

export function reconnectDelay(random = Math.random) {
    return Math.floor(random() * (RECONNECT_JITTER_MS + 1));
}

// Autorização dos canais: só atrasa canais de presença numa reconexão (queda em massa não pode voltar toda no mesmo instante);
// private-inbox e private-users reautorizam na hora, senão perdem eventos entre a reconexão e a releitura.
export function authDelay({ reconnecting, channelName = 'presence-', random = Math.random }) {
    return reconnecting && channelName.startsWith('presence-') ? reconnectDelay(random) : 0;
}

/** O `customHandler` do Echo: espera o atraso e autoriza com o socket de agora (o de antes do atraso pode ter caído). */
export function createAuthHandler({ request, currentSocketId, delayFor, schedule = setTimeout }) {
    return ({ socketId, channelName }, callback) => {
        schedule(() => {
            request(currentSocketId() ?? socketId, channelName)
                .then((r) => (r.ok ? r.json() : Promise.reject(Object.assign(new Error(`HTTP ${r.status}`), { status: r.status }))))
                .then((data) => callback(null, data), (error) => callback(error, null));
        }, delayFor(channelName));
    };
}

/** O mesmo teto do `BroadcastAuthController`. */
const AUTH_BATCH_MAX = 20;

/**
 * Junta num envio só as autorizações pedidas em até `ms` para o mesmo socket. Cada canal recebe a resposta no formato do `fetch`: o negado vira
 * 403, e a falha do lote (rede, 5xx, corpo que não é JSON) chega a todos, para nenhum canal ficar esperando.
 */
export function createAuthBatcher(send, ms, schedule = setTimeout) {
    let open = null;

    return (socketId, channelName) => {
        if (open?.socketId !== socketId || open.channels.length >= AUTH_BATCH_MAX) {
            const batch = { socketId, channels: [] };

            batch.result = new Promise((resolve) => schedule(resolve, ms)).then(async () => {
                if (open === batch) open = null;

                const response = await send(socketId, batch.channels);

                return { status: response.status, auth: response.ok ? await response.json() : null };
            });
            open = batch;
        }

        open.channels.push(channelName);

        return open.result.then(({ status, auth }) => {
            const own = auth?.[channelName] ?? null;

            return { ok: own !== null, status: auth === null || own !== null ? status : 403, json: async () => own };
        });
    };
}

/** Grava a assinatura atual na entrada e diz se mudou desde a última: o relógio só redesenha quando é verdadeiro. */
export function advance(entry, now) {
    const sig = entry.presence.signature(now);
    const changed = sig !== entry.sig;

    entry.sig = sig;

    return changed;
}

/** Abas por usuário guardadas na Equipe: um membro hostil não infla o mapa. */
export const TEAM_TABS_MAX = 10;

/** Valida um whisper `viewing`/`left` do canal `team`: a identidade vem do `meta` (servidor), o resto do `data` (de qualquer membro). */
export function parseViewing(meta, data) {
    const userId = Number(meta?.user_id);

    if (!Number.isInteger(userId) || userId <= 0) return null;
    if (!Number.isInteger(data?.ticket) || data.ticket <= 0) return null;
    if (typeof data.tab !== 'string' || data.tab === '' || data.tab.length > 64) return null;

    return { userId, ticket: data.ticket, tab: data.tab };
}

/** Executa `fn` uma vez por janela de `ms`, não importa quantas chamadas caiam nela; timers injetáveis para teste. */
export function createCoalescer(fn, ms, schedule = setTimeout, cancel = clearTimeout) {
    let timer = null;

    return {
        call() {
            if (timer) return;
            timer = schedule(() => {
                timer = null;
                fn();
            }, ms);
        },
        cancel() {
            cancel(timer);
            timer = null;
        },
    };
}

/** Deixa passar um pedido a cada `ms`: quem responde a `request` não vira eco de uma aba que pede em laço. */
export function createRequestGate(ms = REQUEST_MIN_MS) {
    let last = -Infinity;

    return {
        allow(now) {
            if (now - last < ms) return false;
            last = now;

            return true;
        },
    };
}

/** Quem está vendo qual conversa, lido do canal `team` (tela Equipe): usuário -> avisos por conversa e aba. Ids em texto casam com número. */
export function createTeamViewing(ttl = VIEWING_TTL_MS) {
    const seen = new Map(); // userId -> Map("ticket:aba" -> {ticket, at})
    const key = (ticketId, tab) => `${Number(ticketId)}:${tab}`;

    return {
        viewing(userId, ticketId, tab, now) {
            const id = Number(userId);
            if (!seen.has(id)) seen.set(id, new Map());
            const tabs = seen.get(id);
            tabs.set(key(ticketId, tab), { ticket: Number(ticketId), at: now });

            if (tabs.size > TEAM_TABS_MAX) {
                // Um membro hostil não infla o mapa: sai a aba mais velha.
                const oldest = [...tabs].reduce((a, b) => (b[1].at < a[1].at ? b : a));
                tabs.delete(oldest[0]);
            }
        },
        left(userId, ticketId, tab) {
            seen.get(Number(userId))?.delete(key(ticketId, tab));
        },
        leave(userId) {
            seen.delete(Number(userId));
        },
        clear() {
            seen.clear();
        },
        size: (userId) => seen.get(Number(userId))?.size ?? 0,
        // Ticket do aviso mais novo dentro do TTL entre os aceitos por `accept(ticketId)`, ou null.
        where(userId, now, accept = () => true) {
            let best = null;

            for (const v of seen.get(Number(userId))?.values() ?? []) {
                if (now - v.at < ttl && accept(v.ticket) && (!best || v.at >= best.at)) best = v;
            }

            return best ? best.ticket : null;
        },
    };
}

/** Queda do websocket: a entrada deixa de estar assinada e a presença volta a "desconhecida" (conta como "tem colega"). */
export function markOffline(entry, selfId) {
    entry.subscribed = false;
    entry.presence = createPresence(selfId);
}

// Quantas partes da tela seguram o `private-ticket.N`. Ao chegar a 0 o canal é solto no tique seguinte, e só se ninguém o pegou de
// volta: o morph que troca de conversa destrói o antigo antes de criar o novo, e o cleanup do Livewire ainda faz `stopListening`.
// Nunca `Echo.leave('ticket.N')`: sairia também do `presence-ticket.N`.
export function createChannelRefs(leave, defer = (fn) => setTimeout(fn, 0)) {
    const refs = new Map();
    const count = (id) => refs.get(id) ?? 0;

    return {
        count,
        hold(id) {
            refs.set(id, count(id) + 1);
        },
        release(id) {
            if (count(id) === 0) return;
            refs.set(id, count(id) - 1);
            if (count(id) > 0) return;

            refs.delete(id);
            defer(() => {
                if (count(id) === 0) leave(`private-ticket.${id}`);
            });
        },
    };
}
