// Sino e banner de recuperação dos alertas (resources/views/livewire/alerts). A lógica mora aqui, e não em expressões de atributo,
// porque o build CSP do Alpine (livewire.csp.js) não avalia strings: ver tests/Unit/AlpineCspSubsetTest.php.

import { bellNewWhileOpen, bellOpenChanged } from './bell-seen';
import { consumeEscape } from './escape-consumer.js';
import { panelPosition } from './bell-position.js';

const RECOVERED_MS = 10000;

document.addEventListener('alpine:init', () => {
    // O menu lateral rola (overflow) e cortaria o painel: ele é `fixed`, posicionado abaixo do botão que o abriu.
    window.Alpine.data('alertBell', () => ({
        open: false,
        x: 0,
        y: 0,
        seenState: { timer: null, fired: false },

        // Todos os caminhos de fechar (botão, clique fora, Esc) só mudam `open`: o relógio dos 3 s mora aqui.
        init() {
            const deps = {
                seen: () => this.$wire.seenWhileOpen(),
                release: () => this.$wire.releaseHeld(),
                setTimer: setTimeout,
                clearTimer: clearTimeout,
            };

            this.$watch('open', (open) => bellOpenChanged(open, this.seenState, deps));
            this.$wire.on('bell-new-while-open', () => bellNewWhileOpen(this.seenState, deps));
        },

        get menuStyle() {
            return `left: ${this.x}px; top: ${this.y}px`;
        },

        // Esc na captura da janela: fecha o sino só se estava aberto (o painel da conversa não fecha junto).
        escape(event) {
            if (consumeEscape(this.open, event)) {
                this.open = false;
            }
        },

        toggle(event) {
            const { x, y } = panelPosition(event.currentTarget.getBoundingClientRect(), window.innerWidth);

            this.x = x;
            this.y = y;
            this.open = !this.open;
        },
    }));

    // "WhatsApp voltou" some sozinho em 10 s.
    window.Alpine.data('recoveryBanner', () => ({
        timer: null,

        init() {
            this.timer = setTimeout(() => this.$wire.dismissRecovered(), RECOVERED_MS);
        },

        destroy() {
            clearTimeout(this.timer);
        },
    }));
});
