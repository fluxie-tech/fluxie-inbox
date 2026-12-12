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
// Permissão do balão do navegador: 'granted' | 'denied' | 'default' (não pedida) | 'unsupported' (sem Notification).
export function balloonPermission(permission) {
    return ['granted', 'denied', 'default'].includes(permission) ? permission : 'unsupported';
}

// O interruptor do balão só fica ligado com a permissão concedida.
export function balloonOn(desktop, state) {
    return desktop === true && state === 'granted';
}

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

/**
 * Quando mostrar o aviso "Conectado de novo": só depois de o toast de queda ter aparecido neste carregamento (`appeared` guarda os tipos
 * que `toastKinds` já incluiu), mesmo que a pessoa o tenha fechado. Devolve o novo `appeared` e o que se recuperou agora: `server` com a
 * fase de volta a `ok`, `whatsapp` com nenhum canal caído. Um canal que volta com outro ainda caído não avisa; "reconectando" também não.
 */
export function toastRecovery(appeared, kinds, state, phase) {
    const seen = new Set([...appeared, ...kinds]);
    const recovered = [];

    if (seen.has('server') && phase === 'ok') {
        recovered.push('server');
    }

    if (seen.has('whatsapp') && state.down.length === 0) {
        recovered.push('whatsapp');
    }

    recovered.forEach((kind) => seen.delete(kind));

    return { appeared: [...seen], recovered };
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

// Voltar à aba só relê tudo depois deste tempo fora (ou com o socket fora do ar): antes disso o Reverb não perdeu nada.
export const RETURN_REFRESH_MS = 60_000;

export function shouldRefreshOnReturn(hiddenAt, now, socketState) {
    if (hiddenAt === null || hiddenAt === undefined || now < hiddenAt || now - hiddenAt >= RETURN_REFRESH_MS) {
        return true;
    }

    return socketState !== undefined && socketState !== 'connected';
}

/** A confirmação do "Silenciar som": "Som silenciado até HH:MM" enquanto o silêncio vale, vazio depois. */
export function mutedLabel(settings, now = Date.now()) {
    if (!isMuted(settings, now)) {
        return '';
    }

    const hora = new Date(Date.parse(settings.mute_critical_until)).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });

    return `Som silenciado até ${hora}`;
}

/** Para onde o foco volta ao fechar o toast: o elemento em que a pessoa estava, se ainda está na página e fora do toast; senão o conteúdo. */
export function returnFocusTarget(previous, toast, fallback) {
    return previous?.isConnected && !toast.contains(previous) ? previous : fallback;
}

/** A chave do localStorage do "fechado": por pessoa, para quem entra depois no mesmo navegador não herdar o fechar do outro. */
export function closedKey(userId) {
    return `fluxie-alert-toast-closed:${userId ?? ''}`;
}

/** "WhatsApp desconectado", com os nomes dos canais só quando dizem algo (um canal chamado só "WhatsApp" não repete o título). */
export function whatsappText(names) {
    const only = names.length === 1 && names[0].trim().toLowerCase() === 'whatsapp';

    return names.length === 0 || only ? 'WhatsApp desconectado' : `WhatsApp desconectado: ${names.join(', ')}`;
}
