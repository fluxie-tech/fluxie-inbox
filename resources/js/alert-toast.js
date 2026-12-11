// Toast que fica na queda (WhatsApp desconectado, servidor fora há mais de 30 s): não some sozinho, só quando a pessoa fecha ou a ocorrência
// resolve. O Flux não devolve um toast que se possa fechar por código nem avisa quando a pessoa o fecha, então este é um elemento próprio
// no visual do toast (resources/views/components/alert-toast.blade.php). A regra de quando mostrar é pura (alerts-rules.js, `toastKinds`).
import { closedAfter, parseClosed, toastKinds } from './alerts-rules.js';

const KEY = 'fluxie-alert-toast-closed';
const alertState = () => window.Alpine.store('alertState');

function read() {
    try {
        return parseClosed(window.localStorage.getItem(KEY));
    } catch {
        return {};
    }
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('alertToast', () => ({
        // O que a pessoa já fechou; vem do localStorage (vale entre abas e F5). Sem armazenamento, vale só nesta aba.
        closed: read(),

        init() {
            // Fechado noutra aba: o evento `storage` fecha este também.
            window.addEventListener('storage', (event) => {
                if (event.key === KEY || event.key === null) {
                    this.closed = read();
                }
            });
            this.$watch('kinds', () => this.sync());
            this.sync();
        },

        get kinds() {
            const state = alertState();

            return toastKinds(state, state.phase, state.droppedAt ?? null, this.closed);
        },

        get showWhatsapp() {
            return this.kinds.includes('whatsapp');
        },

        get showServer() {
            return this.kinds.includes('server');
        },

        get whatsappText() {
            return `WhatsApp desconectado: ${alertState().down.join(', ')}`;
        },

        // Camada superior (`popover`): fica acima do toast do Flux e de diálogos que abrem depois; sem nada a mostrar, fecha.
        sync() {
            const root = this.$el;

            if (typeof root.showPopover !== 'function') {
                return;
            }

            if (this.kinds.length === 0) {
                root.matches(':popover-open') && root.hidePopover();
            } else if (!root.matches(':popover-open')) {
                root.showPopover();
                document.dispatchEvent(new CustomEvent('alert-toast-show'));
            }
        },

        close(kind) {
            this.closed = closedAfter(this.closed, kind, alertState(), Date.now());

            try {
                window.localStorage.setItem(KEY, JSON.stringify(this.closed));
            } catch {
                // sem armazenamento: o fechar vale só enquanto a aba não recarrega
            }

            // O botão some com o toast: o foco vai para o conteúdo em vez de cair no início da página.
            document.getElementById('conteudo')?.focus({ preventScroll: true });
        },
    }));
});
