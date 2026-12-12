// Quem está vendo a conversa e quem está digitando nela (canal de presença `ticket.{id}`; ver resources/js/presence-state.js).
//
// Um canal por conversa, com contagem de referências: várias partes da tela pedem o mesmo `watch`. O estado puro vive em
// presence-state.js; aqui só ficam o Echo, o relógio de 1 s (só com canal assinado) e a reatividade do Alpine (`version`).

import {
    advance, createChannelRefs, createPresence, firstName, initialsBadge, markOffline, REQUEST_MIN_MS, typingLabel, VIEWING_HEARTBEAT_MS,
} from './presence-state.js';

// Id aleatório desta aba: duas abas do mesmo usuário não se apagam ao fechar uma.
const TAB = (() => {
    const fresh = Math.random().toString(36).slice(2);

    try {
        const saved = sessionStorage.getItem('presence-tab');

        if (saved) return saved;
        sessionStorage.setItem('presence-tab', fresh);
    } catch {
        // sessionStorage bloqueado: vale o id desta carga da página.
    }

    return fresh;
})();

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;
    const rawSelf = Number(document.querySelector('meta[name="alert-user"]')?.content);
    const selfId = Number.isInteger(rawSelf) && rawSelf > 0 ? rawSelf : null;

    Alpine.store('ticketPresence', {
        version: 0,
        entries: {},
        clock: null,
        offlineBound: false,
        channels: createChannelRefs((name) => window.Echo?.leaveChannel(name)),

        watch(ticketId) {
            if (!window.Echo || selfId === null) return;
            this.bindOffline();

            const entry = (this.entries[ticketId] ??= { refs: 0, presence: createPresence(selfId), subscribed: false, viewingOn: false, beat: 0, asked: 0, sig: '' });

            if (entry.refs++ === 0) {
                advance(entry, Date.now()); // só na criação: um segundo `watch` não pode gravar a assinatura sem redesenhar
                this.subscribe(ticketId);
            }
            this.clock ??= setInterval(() => this.tick(), 1000);
        },

        // Queda do websocket: o `here` repovoa depois que o pusher-js reassina.
        bindOffline() {
            const connection = window.Echo.connector?.pusher?.connection;

            if (this.offlineBound || !connection) return;

            this.offlineBound = true;
            connection.bind('state_change', ({ current }) => {
                if (current === 'connected') return;

                Object.values(this.entries).forEach((entry) => {
                    markOffline(entry, selfId);
                    advance(entry, Date.now());
                });
                this.version++;
            });
        },

        unwatch(ticketId) {
            const entry = this.entries[ticketId];

            if (!entry || --entry.refs > 0) return;

            this.notViewing(ticketId);
            window.Echo.leaveChannel(`presence-ticket.${ticketId}`);
            delete this.entries[ticketId];

            if (Object.keys(this.entries).length === 0) {
                clearInterval(this.clock);
                this.clock = null;
            }
        },

        subscribe(ticketId) {
            const entry = this.entries[ticketId];
            // O evento já redesenha: grava a assinatura para o relógio não redesenhar de novo pela mesma mudança.
            const bump = () => {
                advance(entry, Date.now());
                this.version++;
            };

            window.Echo.join(`ticket.${ticketId}`)
                // Também dispara de novo quando o pusher-js reassina após uma queda: recomeça o estado deste canal.
                .here((list) => {
                    entry.subscribed = true;
                    entry.asked = 0;
                    entry.presence = createPresence(selfId);
                    entry.presence.members(list);
                    this.announce(ticketId, true);
                    this.request(ticketId);
                    bump();
                })
                .joining((member) => {
                    entry.presence.join(member);
                    this.announce(ticketId, true);
                    bump();
                })
                .leaving((member) => {
                    entry.presence.leave(member.id);
                    bump();
                })
                // A identidade vem só do 2º argumento (metadata.user_id, preenchido pelo servidor), nunca do data.
                .listenForWhisper('viewing', (data, meta) => {
                    entry.presence.viewing(meta.user_id, data?.tab, Date.now());
                    bump();
                })
                .listenForWhisper('left', (data, meta) => {
                    entry.presence.left(meta.user_id, data?.tab);
                    bump();
                })
                // Callback de websocket não sofre o limite de timers da aba oculta: responde na hora.
                .listenForWhisper('request', () => this.announce(ticketId, true))
                .listen('.agent.typing', (e) => {
                    entry.presence.typing(e.user_id, e.on, e.recording, Date.now());
                    bump();
                });
        },

        whisper(ticketId, event, data) {
            // Antes de assinar o canal não há por onde falar: o `here` repete o aviso depois.
            try {
                window.Echo.join(`ticket.${ticketId}`).whisper(event, data);
            } catch {
                // conexão caída: o próximo batimento tenta de novo.
            }
        },

        announce(ticketId, force = false) {
            const entry = this.entries[ticketId];

            // Antes do `here` o canal não está assinado e o Reverb rejeitaria o whisper: o `here` anuncia depois.
            if (!entry?.viewingOn || !entry.subscribed || (!force && Date.now() - entry.beat < 1000)) return;

            entry.beat = Date.now();
            this.whisper(ticketId, 'viewing', { tab: TAB });
            this.whisperTeam('viewing', { ticket: Number(ticketId), tab: TAB });
        },

        // A tela Equipe lê quem vê o quê pelo canal `team`, sem assinar um canal por conversa.
        whisperTeam(event, data) {
            try {
                window.Echo.join('team').whisper(event, data);
            } catch {
                // canal ainda não assinado ou conexão caída: o próximo batimento repete.
            }
        },

        // Resposta ao `request` do canal `team`: reanuncia as conversas abertas nesta aba.
        announceTeam() {
            Object.entries(this.entries).forEach(([id, entry]) => {
                if (entry.viewingOn) this.whisperTeam('viewing', { ticket: Number(id), tab: TAB });
            });
        },

        request(ticketId) {
            const entry = this.entries[ticketId];

            if (!entry?.subscribed || Date.now() - entry.asked < REQUEST_MIN_MS) return;

            entry.asked = Date.now();
            this.whisper(ticketId, 'request', {});
        },

        viewing(ticketId) {
            const entry = this.entries[ticketId];

            if (!entry) return;

            entry.viewingOn = true;
            this.announce(ticketId, true);
        },

        notViewing(ticketId) {
            const entry = this.entries[ticketId];

            if (!entry?.viewingOn) return;

            entry.viewingOn = false;
            this.whisperTeam('left', { ticket: Number(ticketId), tab: TAB });
            if (!entry.subscribed) return;
            this.whisper(ticketId, 'left', { tab: TAB });
        },

        tick() {
            const now = Date.now();

            let changed = false;

            Object.entries(this.entries).forEach(([id, entry]) => {
                if (entry.viewingOn && now - entry.beat >= VIEWING_HEARTBEAT_MS) this.announce(id, true);
                if (entry.presence.needsRequest(now)) this.request(id);

                if (advance(entry, now)) changed = true;
            });

            if (changed) this.version++;
        },

        // Leituras reativas: ler `version` ensina o Alpine a reavaliar quando algo muda (o estado puro não é reativo).
        read(ticketId, fn) {
            void this.version;
            const entry = this.entries[ticketId];

            return entry ? fn(entry.presence, Date.now()) : null;
        },

        viewers: (ticketId) => Alpine.store('ticketPresence').read(ticketId, (p, now) => p.viewers(now)) ?? [],
        typist: (ticketId) => Alpine.store('ticketPresence').read(ticketId, (p, now) => p.typist(now)),
        typingText: (ticketId) => typingLabel(Alpine.store('ticketPresence').typist(ticketId)),
        known: (ticketId) => Alpine.store('ticketPresence').read(ticketId, (p) => p.known()) ?? false,
        // Só colega confirmado conta. Presença ainda desconhecida vale "sem colega": o campo de resposta aparece direto, sem piscar o Assumir
        // (a corrida de dois envios quem resolve é o servidor, `ReplyClaim`).
        colleagueViewing(ticketId) {
            return this.known(ticketId) && this.viewers(ticketId).length > 0;
        },
        // "Maria também está aqui" (primeiro nome do primeiro colega), ou '' sem colega conhecido: o Blade só chama (build CSP do Alpine).
        colleagueLabel(ticketId) {
            const first = this.viewers(ticketId)[0];

            return first ? `${firstName(first.name) || 'Alguém'} também está aqui` : '';
        },
    });

    // Iniciais de quem vê, no cabeçalho da conversa (até 3 e "+N").
    Alpine.data('ticketViewers', (ticketId) => ({
        init() {
            const store = Alpine.store('ticketPresence');

            store.watch(ticketId);
            store.viewing(ticketId);
        },
        get badge() {
            return initialsBadge(Alpine.store('ticketPresence').viewers(ticketId));
        },
        get shown() {
            return this.badge.shown;
        },
        get any() {
            return this.badge.shown.length > 0;
        },
        get extraLabel() {
            return this.badge.extra > 0 ? `+${this.badge.extra}` : '';
        },
        get description() {
            const names = Alpine.store('ticketPresence').viewers(ticketId).map((v) => v.name);

            return names.length ? `Vendo esta conversa: ${names.join(', ')}` : '';
        },
        destroy() {
            const store = Alpine.store('ticketPresence');

            store.notViewing(ticketId);
            store.unwatch(ticketId);
        },
    }));

    // Segura o `private-ticket.N` enquanto a conversa está na tela (o canal em si é assinado por quem escuta: Transcript, TicketTags).
    Alpine.data('ticketChannel', (ticketId) => ({
        init() {
            Alpine.store('ticketPresence').channels.hold(ticketId);
        },
        destroy() {
            Alpine.store('ticketPresence').channels.release(ticketId);
        },
    }));

    const store = Alpine.store('ticketPresence');

    // Aba que volta ao primeiro plano: pede quem está vendo e se anuncia (os timers dela ficaram limitados em segundo plano).
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState !== 'visible') return;

        Object.keys(store.entries).forEach((id) => {
            store.request(id);
            store.announce(id, true);
        });
    });

    // Fechar a aba não passa por `destroy`: avisa que saiu (sem esperar resposta).
    // Página que volta do bfcache (`persisted`) não recria o Alpine: reanuncia as conversas que `pagehide` tinha encerrado.
    let hidden = [];

    window.addEventListener('pagehide', () => {
        hidden = Object.entries(store.entries).filter(([, entry]) => entry.viewingOn).map(([id]) => id);
        hidden.forEach((id) => store.notViewing(id));
    });

    window.addEventListener('pageshow', (event) => {
        if (event.persisted) hidden.forEach((id) => store.viewing(id));
        hidden = [];
    });
});
