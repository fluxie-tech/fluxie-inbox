import { conversationOf } from './presence-state.js';

// Quem da equipe está online (canal de presença `team`). Entra uma vez por página logada; o wire:navigate não recarrega este módulo.

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;
    const selfId = Number(document.querySelector('meta[name="alert-user"]')?.content);

    Alpine.store('teamPresence', {
        list: [],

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
        const norm = (m) => ({ ...m, id: Number(m.id) });

        window.Echo.join('team')
            .here((list) => { store.list = list.map(norm); })
            .joining((m) => { store.list = [...store.list.filter((x) => x.id !== Number(m.id)), norm(m)]; })
            .leaving((m) => { store.list = store.list.filter((x) => x.id !== Number(m.id)); });
    }

    // Lista de pessoas do Transferir: <option> não aceita cor nem ícone, então quem está online ganha " · online" no texto.
    // O Livewire repõe o texto do servidor ao redesenhar; o observador reaplica (só escreve se mudou, então não entra em laço).
    Alpine.data('onlineOptions', () => ({
        observer: null,

        init() {
            const apply = () => this.$el.querySelectorAll('option[data-online-user]').forEach((option) => {
                const base = option.textContent.replace(/ · online$/, '');
                const text = Alpine.store('teamPresence').online(option.dataset.onlineUser) ? `${base} · online` : base;

                if (option.textContent !== text) option.textContent = text;
            });

            this.observer = new MutationObserver(apply);
            this.observer.observe(this.$el, { childList: true, subtree: true, characterData: true });
            apply();
            // $watch morre com o componente (Alpine.effect solto ficaria vivo preso ao DOM removido); a lista é sempre trocada, nunca mutada.
            this.$watch(() => Alpine.store('teamPresence').list, apply);
        },

        destroy() {
            this.observer?.disconnect();
        },
    }));

    // Linha da tela Equipe: online pelo canal `team`; a conversa vem dos `viewers` das conversas assinadas na página (`data-team-watch`).
    Alpine.data('teamMember', (userId) => ({
        get online() {
            return Alpine.store('teamPresence').online(userId);
        },
        get where() {
            const presence = Alpine.store('ticketPresence');

            // Ler `version` sempre ensina o Alpine a reavaliar, mesmo quando ainda não há conversa na página.
            void presence.version;

            const list = [...document.querySelectorAll('[data-team-watch]')].map((el) => ({
                id: Number(el.dataset.teamWatch),
                protocol: el.dataset.protocol,
                contact: el.dataset.contact,
                viewerIds: presence.viewers(Number(el.dataset.teamWatch)).map((v) => v.id),
            }));
            const found = conversationOf(userId, list);

            return found && { href: `/inbox?ticket=${found.id}`, protocol: found.protocol, contact: found.contact };
        },
    }));
});
