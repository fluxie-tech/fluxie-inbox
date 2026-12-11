// Sino e banner de recuperação dos alertas (resources/views/livewire/alerts). A lógica mora aqui, e não em expressões de atributo,
// porque o build CSP do Alpine (livewire.csp.js) não avalia strings: ver tests/Unit/AlpineCspSubsetTest.php.

import { bellNewWhileOpen, bellOpenChanged } from './bell-seen';
import { consumeEscape } from './escape-consumer.js';
import { panelPosition } from './bell-position.js';
import { alertStates, mutedLabel, whatsappText } from './alerts-rules.js';

// "Agora" do sino: os estados vêm do store que o alerts.js alimenta a partir do Banner.
const alertState = () => window.Alpine.store('alertState');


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

        get states() {
            return alertStates(alertState(), alertState().phase);
        },

        get hasProblem() {
            return this.states.dot;
        },

        get showWhatsapp() {
            return this.states.whatsapp;
        },

        get showConnection() {
            return this.states.connection;
        },

        get showSla() {
            return this.states.sla;
        },

        get whatsappText() {
            return whatsappText(alertState().down);
        },

        // Confirma o "Silenciar som" (a linha é uma região `status`: o leitor de tela anuncia quando o texto aparece).
        get mutedText() {
            return mutedLabel({ mute_critical_until: alertState().muteUntil }, Date.now());
        },

        get slaText() {
            const count = alertState().breached;

            return count === 1 ? '1 conversa fora do SLA' : `${count} conversas fora do SLA`;
        },

        // O silêncio é do Banner (grava a preferência e avisa o alerts.js): aqui só se pede.
        mute(minutes) {
            window.Livewire.dispatchTo('alerts.banner', 'mute-critical', { minutes });
        },

        get menuStyle() {
            return `left: ${this.x}px; top: ${this.y}px`;
        },

        // Esc na captura da janela: fecha o sino só se estava aberto (o painel da conversa não fecha junto).
        escape(event) {
            if (consumeEscape(this.open, event)) {
                // O foco estava num botão do painel, que vai esconder: devolve ao sino em vez de deixá-lo cair no <body>.
                if (this.$el.contains(document.activeElement)) {
                    this.$refs.trigger.focus();
                }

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
});
