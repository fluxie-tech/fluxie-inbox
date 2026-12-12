import { createCoalescer, createRequestGate, createTeamViewing, memberState, countMemberStates, parseViewing } from './presence-state.js';

// Quem da equipe está online (canal de presença `team`). Entra uma vez por página logada; o wire:navigate não recarrega este módulo.

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;
    const selfId = Number(document.querySelector('meta[name="alert-user"]')?.content);

    Alpine.store('teamPresence', {
        list: [],
        // Quem vê qual conversa (avisos do canal `team`); `tickets` vem da página Equipe; `version` ensina o Alpine a reavaliar.
        viewing: createTeamViewing(),
        tickets: {},
        ids: [], // as pessoas da tabela (ativas), lidas do HTML (`data-team-ids`), para o cartão "Online agora"
        away: [], // quem está sem uso há 10 min, lido do HTML da tela Equipe (`data-team-away`)
        version: 0,
        joined: false, // verdadeiro entre o `here` e uma queda do socket

        counts() {
            void this.version;

            return countMemberStates(this.ids, this.list.map((m) => m.id), this.away);
        },

        online(userId) {
            return this.list.some((m) => m.id === Number(userId));
        },

        members() {
            return this.list;
        },
    });

    // Página de convidado não tem o meta (nem canal autorizado).
    if (selfId && window.Echo) {
        const store = Alpine.store('teamPresence');
        const answer = createRequestGate();
        const norm = (m) => ({ ...m, id: Number(m.id) });

        window.Echo.join('team')
            .here((list) => {
                store.list = list.map(norm);
                store.joined = true;
                // Os whispers de antes da assinatura se perderam: reanuncia a conversa aberta agora, sem esperar o batimento de 15 s.
                Alpine.store('ticketPresence').announceTeam();
            })
            .joining((m) => { store.list = [...store.list.filter((x) => x.id !== Number(m.id)), norm(m)]; })
            .leaving((m) => {
                store.list = store.list.filter((x) => x.id !== Number(m.id));
                store.viewing.leave(m.id);
                store.version++;
            })
            // A identidade vem só do 2º argumento (metadata.user_id, preenchido pelo servidor), nunca do data.
            .listenForWhisper('viewing', (data, meta) => {
                const v = parseViewing(meta, data);
                if (!v) return;
                store.viewing.viewing(v.userId, v.ticket, v.tab, Date.now());
                store.version++;
            })
            .listenForWhisper('left', (data, meta) => {
                const v = parseViewing(meta, data);
                if (!v) return;
                store.viewing.left(v.userId, v.ticket, v.tab);
                store.version++;
            })
            .listenForWhisper('request', () => {
                if (answer.allow(Date.now())) Alpine.store('ticketPresence').announceTeam();
            });

        // Queda do socket: os avisos ficam velhos; o `here` seguinte e o `request` da Equipe repovoam.
        window.Echo.connector?.pusher?.connection?.bind('state_change', ({ current }) => {
            if (current === 'connected') return;
            store.viewing.clear();
            store.joined = false;
            store.version++;
        });
    }

    // Linha da tela Equipe: online pelo canal `team`; a conversa vem dos avisos `viewing` do mesmo canal.
    Alpine.data('teamMember', (userId) => ({
        get online() {
            return Alpine.store('teamPresence').online(userId);
        },
        get state() {
            const store = Alpine.store('teamPresence');

            void store.version;

            return memberState(this.online, store.away.includes(Number(userId)));
        },
        get where() {
            const store = Alpine.store('teamPresence');

            // Ler `version` sempre ensina o Alpine a reavaliar, mesmo quando ainda não há aviso.
            void store.version;

            const ticket = store.tickets[store.viewing.where(userId, Date.now(), (id) => id in store.tickets)];

            return ticket && { href: `/inbox?ticket=${ticket.id}`, protocol: ticket.protocol, contact: ticket.contact };
        },
    }));

    // Tela Equipe: lê as conversas abertas do HTML (`data-team-tickets`, de novo a cada redesenho do componente), pede os avisos uma
    // vez, vence os avisos por um relógio de 5 s e pede o redesenho a cada `ticket.updated` com um freio de 1,5 s.
    Alpine.data('teamBoard', () => ({
        stopHook: null,
        clock: null,
        sig: '',

        init() {
            const store = Alpine.store('teamPresence');

            this.refresh = createCoalescer(() => this.$wire.$refresh(), 1500);
            this.onUpdated = () => this.refresh.call();

            this.readTickets();
            this.stopHook = window.Livewire.hook('commit', ({ component, succeed }) => {
                if (component.id === this.$wire.$id) succeed(() => this.$nextTick(() => this.readTickets()));
            });
            this.clock = setInterval(() => this.tick(), 5000);
            window.Echo?.private('inbox').listen('.ticket.updated', this.onUpdated);
            // Pede os avisos ao entrar e de novo a cada reentrada no canal (o `here` depois de uma queda).
            const ask = () => Alpine.store('ticketPresence').whisperTeam('request', {});

            if (store.joined) ask();
            this.$watch(() => store.joined, (joined) => joined && ask());
        },

        readTickets() {
            const raw = JSON.parse(this.$el.dataset.teamTickets || '{}');
            const store = Alpine.store('teamPresence');

            store.tickets = Object.fromEntries(Object.entries(raw).map(([id, t]) => [id, { ...t, id: Number(id) }]));
            store.away = JSON.parse(this.$el.dataset.teamAway || '[]').map(Number);
            store.ids = JSON.parse(this.$el.dataset.teamIds || '[]').map(Number);
            store.version++;
        },

        // Só redesenha as linhas quando alguém mudou de conversa (ou o aviso venceu).
        tick() {
            const store = Alpine.store('teamPresence');
            const now = Date.now();
            const sig = store.list.map((m) => `${m.id}:${store.viewing.where(m.id, now, (id) => id in store.tickets)}`).join(',');

            if (sig === this.sig) return;
            this.sig = sig;
            store.version++;
        },

        destroy() {
            this.stopHook?.();
            clearInterval(this.clock);
            this.refresh.cancel();
            window.Echo?.private('inbox').stopListening('.ticket.updated', this.onUpdated);
        },
    }));
});
