// Blocos recolhíveis do painel de detalhes (`x-disclosure remember`): lembram aberto/fechado neste navegador (`localStorage`,
// `fluxie:details:<chave>` = '1' aberto, '0' fechado). Sem storage, vale o padrão do bloco. Fica aqui por causa do build CSP do Alpine.

const PREFIX = 'fluxie:details:';

export function readOpen(storage, key, fallback) {
    try {
        const raw = storage.getItem(PREFIX + key);

        return raw === '1' ? true : raw === '0' ? false : fallback;
    } catch {
        return fallback;
    }
}

export function writeOpen(storage, key, open) {
    try {
        storage.setItem(PREFIX + key, open ? '1' : '0');
    } catch {
        // storage bloqueado: vale só nesta página
    }
}

// Sem `document` (teste no node) só as funções puras existem.
globalThis.document?.addEventListener('alpine:init', () => {
    window.Alpine.data('detailsMemory', (key, fallback) => ({
        current: fallback,

        init() {
            this.current = readOpen(window.localStorage, key, fallback);
            this.$el.open = this.current;
        },

        // O `toggle` também dispara quando o `init` muda `open`; só grava o que o usuário mudou.
        remember() {
            if (this.$el.open === this.current) return;

            this.current = this.$el.open;
            writeOpen(window.localStorage, key, this.current);
        },
    }));

    // Bloco que se fecha por evento do servidor (ex.: senha trocada): `x-data="detailsClose" x-on:<evento>.window="close"`.
    window.Alpine.data('detailsClose', () => ({
        close() {
            this.$el.open = false;
            this.$el.querySelector('summary')?.focus();
        },
    }));
});
