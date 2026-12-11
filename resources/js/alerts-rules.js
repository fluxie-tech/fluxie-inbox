// Regras puras dos alertas: o que toca, repete e vira balão. Só `kind` e as preferências entregues pelo servidor
// (ver App\Support\AlertSettings::toArray()); sem DOM, para dar para testar com `node --test tests/js`.

export const CRITICAL_REPEAT_MS = 60_000;
export const GRAVE_REPEAT_MS = 120_000;
// Depois disto o som para sozinho: um aviso que repete sem parar vira atrito com a equipe.
export const MAX_REPEATS = 30;

export function isMuted(settings, now = Date.now()) {
    const until = Date.parse(settings.mute_critical_until ?? '');

    return Number.isFinite(until) && until > now;
}

/** O som a tocar (`comum`, `sla` ou `critico`), ou null para ficar em silêncio. */
export function soundFor(kind, settings, ctx = {}) {
    const sound = settings.sound ?? {};

    switch (kind) {
        case 'message': {
            // A conversa que já está aberta na tela, com a aba em foco, não precisa de som.
            const open = ctx.openTicketId != null && ctx.ticketId === ctx.openTicketId && ctx.focused;

            return sound.message && !open ? 'comum' : null;
        }
        case 'queue':
            return sound.queue ? 'comum' : null;
        case 'assigned':
        case 'mention':
            return sound.assigned ? 'comum' : null;
        case 'sla_warn':
        case 'sla_breached':
            return sound.sla ? 'sla' : null;
        case 'connection_down': {
            // Sem som ligado não há o que tocar; sem gesto o navegador bloqueia o áudio (undefined = sem a API, conta como liberado).
            const anySound = Object.values(sound).some(Boolean);

            return isMuted(settings, ctx.now) || ctx.activated === false || !anySound ? null : 'critico';
        }
        default:
            return null;
    }
}

/** Intervalo da repetição em ms, ou null quando o tipo não repete (ou o usuário desligou a repetição). */
export function repeatMs(kind, settings) {
    if (!settings.repeat) {
        return null;
    }

    return { connection_down: CRITICAL_REPEAT_MS, sla_breached: GRAVE_REPEAT_MS }[kind] ?? null;
}

/** Balão do navegador: só os graves, só com permissão e ligado; o SLA desligado cala também o balão do SLA. */
export function wantsBalloon(kind, settings, permission) {
    if (!settings.desktop_notifications || permission !== 'granted') {
        return false;
    }

    return kind === 'connection_down' || (kind === 'sla_breached' && Boolean(settings.sound?.sla));
}

/**
 * Abre o contexto de áudio já no carregamento da página (criar não exige gesto): é ele quem diz se o navegador deixa tocar
 * (`running`) ou ainda bloqueia (`suspended`). Sem isso a faixa "Som desligado" aparecia a cada refresh, antes de alguém perguntar.
 * `null` quando não há Web Audio ou o navegador recusa criar.
 */
export function openAudio(AudioContextClass) {
    try {
        return AudioContextClass ? new AudioContextClass() : null;
    } catch {
        return null;
    }
}

/**
 * A faixa "Som desligado neste navegador" some se nada está configurado para tocar, se o áudio já está liberado ou se este navegador
 * já o liberou antes (`remembered`): depois de um refresh o navegador pede um gesto de novo, mas o primeiro clique em qualquer lugar
 * da tela o libera, e pedir o clique a cada refresh só incomoda. Com um alerta crítico ativo (conexão caída, SLA estourado) e o áudio
 * ainda bloqueado, a faixa volta: o som não vai tocar e a pessoa precisa saber.
 */
export function audioStripHidden(settings, audio, remembered = false, critical = false) {
    const silent = !Object.values(settings.sound ?? {}).some(Boolean) || audio?.state === 'running';

    return silent || (remembered && !critical);
}

// Dispensar uma faixa do topo: esconde por um prazo (`ms`) e ela volta sozinha. `store`: onde a dispensa fica guardada, `local`
// (localStorage, vale entre abas e visitas) ou `session` (sessionStorage, só nesta aba). `ms: null` (sem prazo) segue aceito,
// mas nenhuma regra o usa hoje.
// `grows`: só volta quando o número aumenta (SLA). `set`: a assinatura é uma lista (canais fora do ar) e só volta com item novo
// (um canal que se recupera não reabre a faixa). Nos demais, qualquer assinatura diferente (o problema mudou) traz a faixa de volta.
export const DISMISSALS = {
    offline: { ms: 60000, store: 'local' },
    whatsapp: { ms: 120000, store: 'local', set: true },
    sla: { ms: 180000, store: 'local', grows: true },
    recovered: { ms: 10000, store: 'session' },
};

// A queda da conexão com o servidor é "reconectando" (âmbar) nos primeiros 30 s e grave (vermelha) depois.
export const RECONNECT_GRACE_MS = 30_000;

/** Estado do Pusher → conexão caída? Só `connected` levanta o aviso; `connecting` e `initialized` (cada tentativa) mantêm o que já era. */
export function nextOffline(current, offline) {
    if (['unavailable', 'disconnected', 'failed'].includes(current)) {
        return true;
    }

    return current === 'connected' ? false : offline;
}

/** Fase da conexão: sem marca de queda trata como grave; relógio para trás conta como recém-caída. */
export function connectionPhase(offline, droppedAt, now) {
    if (!offline) {
        return 'ok';
    }

    return droppedAt !== null && now - droppedAt < RECONNECT_GRACE_MS ? 'reconnecting' : 'down';
}

/**
 * Quais estados valem agora, a partir do que o servidor publica (`down`: nomes dos canais caídos; `breached`: estourados que a pessoa
 * recebe) e da fase da conexão com o servidor. `soundConnection`: o som repetido da conexão (canal caído ou servidor fora há mais de 30 s);
 * `connection`: a linha "Sem conexão com o servidor"; `dot`: o ponto vermelho do sino.
 */
export function alertStates(state, phase) {
    const whatsapp = state.down.length > 0;
    const sla = state.breached > 0;

    const connection = phase === 'down';

    return { whatsapp, sla, connection, soundConnection: whatsapp || connection, dot: whatsapp || sla || connection };
}

/** O estado publicado pelo Banner (JSON no nó da página); ausente ou ilegível mantém o `previous` (o nó some no meio de um `wire:navigate`). */
export function parseAlertState(raw, previous) {
    try {
        const state = JSON.parse(raw);

        // `signature`: a ocorrência de cada canal caído (id@down_since, ver Banner); o toast conta o "fechar" por ela.
        if (Array.isArray(state.down) && state.down.every((name) => typeof name === 'string') && Number.isInteger(state.breached) && state.breached >= 0 && typeof state.signature === 'string') {
            return { down: state.down, breached: state.breached, signature: state.signature };
        }
    } catch {
        // cai no estado anterior
    }

    return previous;
}

/**
 * Quais toasts que ficam valem agora ("whatsapp", "server"), pelo estado publicado, a fase da conexão, o instante da queda (`droppedAt`)
 * e o que a pessoa já fechou (`closed`, ver `closedAfter`). Conta pelo fechar, não pelo mostrar: enquanto a ocorrência vale e ninguém
 * fechou, o toast aparece (F5, outra aba). WhatsApp: volta só com canal novo ou o mesmo caído de novo (assinatura nova); um canal que
 * se recupera não reabre. Servidor: volta só se a queda começou depois do fechar.
 */
export function toastKinds(state, phase, droppedAt, closed = {}) {
    const kinds = [];
    const seen = new Set(String(closed.whatsapp ?? '').split(','));

    if (state.down.length > 0 && state.signature.split(',').some((item) => !seen.has(item))) {
        kinds.push('whatsapp');
    }

    if (phase === 'down' && !(typeof closed.server === 'number' && droppedAt !== null && closed.server >= droppedAt)) {
        kinds.push('server');
    }

    return kinds;
}

/** O que fica guardado depois de a pessoa fechar o toast `kind`: a assinatura do WhatsApp ou a hora do fechar do servidor. */
export function closedAfter(closed, kind, state, now) {
    return kind === 'whatsapp' ? { ...closed, whatsapp: state.signature } : { ...closed, server: now };
}

/** O que o navegador guardou dos toasts fechados; ausente ou ilegível vale como nada fechado. */
export function parseClosed(raw) {
    try {
        const closed = JSON.parse(raw);
        const out = {};

        if (typeof closed?.whatsapp === 'string') out.whatsapp = closed.whatsapp;
        if (typeof closed?.server === 'number') out.server = closed.server;

        return out;
    } catch {
        return {};
    }
}

/** A entrada que o navegador guarda ao dispensar a faixa `kind`. */
export function dismissEntry(kind, now, signature) {
    const ms = DISMISSALS[kind]?.ms ?? null;

    return { until: ms === null ? null : now + ms, signature: String(signature) };
}

/** A dispensa ainda vale? Entrada inválida, vencida, de prazo absurdo ou com o problema pior não esconde nada. */
export function isDismissed(entry, now, signature, kind) {
    const rule = DISMISSALS[kind];

    if (!rule || typeof entry !== 'object' || entry === null || typeof entry.signature !== 'string') {
        return false;
    }

    const { until } = entry;

    if (until !== null) {
        // Relógio mudado para trás: um prazo além do dobro do combinado é lixo, não dispensa.
        if (typeof until !== 'number' || !Number.isFinite(until) || now >= until || until - now > rule.ms * 2) {
            return false;
        }
    } else if (rule.ms !== null) {
        return false;
    }

    if (rule.grows) {
        const saved = Number(entry.signature);

        // Assinatura guardada que não é número (entrada corrompida) não esconde nada.
        return Number.isFinite(saved) && entry.signature !== '' && !(Number(signature) > saved);
    }

    if (rule.set) {
        const saved = new Set(entry.signature.split(','));

        return signature.split(',').every((item) => saved.has(item));
    }

    return signature === entry.signature;
}

/** Em quantos ms vence a próxima dispensa à vista (menor `until` futuro; `kind` aplica o teto de 2x a regra), ou null se nenhuma vence. */
export function nextDismissExpiry(entries, now) {
    const waits = entries
        .filter((entry) => entry && typeof entry.until === 'number' && Number.isFinite(entry.until) && entry.until > now)
        .filter((entry) => !DISMISSALS[entry.kind] || DISMISSALS[entry.kind].ms === null || entry.until - now <= DISMISSALS[entry.kind].ms * 2)
        .map((entry) => entry.until - now);

    return waits.length ? Math.min(...waits) : null;
}

// Voltar à aba só relê tudo depois deste tempo fora (ou com o socket fora do ar): antes disso o Reverb não perdeu nada.
export const RETURN_REFRESH_MS = 60_000;

export function shouldRefreshOnReturn(hiddenAt, now, socketState) {
    if (hiddenAt === null || hiddenAt === undefined || now < hiddenAt || now - hiddenAt >= RETURN_REFRESH_MS) {
        return true;
    }

    return socketState !== undefined && socketState !== 'connected';
}
