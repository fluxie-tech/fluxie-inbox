// Toast que fica na queda (WhatsApp desconectado, servidor fora há mais de 30 s): não some sozinho, só quando a pessoa fecha ou a ocorrência
// resolve. O Flux não devolve um toast que se possa fechar por código nem avisa quando a pessoa o fecha, então este é um elemento próprio
// no visual do toast (resources/views/components/alert-toast.blade.php). A regra de quando mostrar é pura (alerts-rules.js, `toastKinds`).
import { closedAfter, closedKey, parseClosed, returnFocusTarget, toastKinds, toastRecovery, whatsappText } from './alerts-rules.js';

// "Conectado de novo" fica este tempo (também com reduced-motion: não há transição, ele só some).
const NOTICE_MS = 4000;
const NOTICE_TEXT = { server: 'Conectado de novo. As mensagens estão em dia.', whatsapp: 'WhatsApp conectado de novo' };
// Região de leitor de tela fora do popover (fechado ele não anuncia): o texto entra uma vez e sai com o aviso.
const status = () => document.querySelector('[data-alert-toast-status]');

// Por pessoa: quem entra depois no mesmo navegador não herda o "fechado" do outro.
const key = () => closedKey(document.querySelector('meta[name="alert-user"]')?.content);
const alertState = () => window.Alpine.store('alertState');

function read() {
    try {
        return parseClosed(window.localStorage.getItem(key()));
    } catch {
        return {};
    }
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('alertToast', () => ({
        // O que a pessoa já fechou; vem do localStorage (vale entre abas e F5). Sem armazenamento, vale só nesta aba.
        closed: read(),

        // Onde a pessoa estava antes de ir ao toast (o X, com o mouse, tira o foco de lá): para onde o foco volta ao fechar.
        previous: null,

        // Tipos de toast de queda que já apareceram neste carregamento, e o aviso "Conectado de novo" em exibição (`server` ou `whatsapp`).
        appeared: [],
        notice: null,
        noticeTimer: null,

        init() {
            document.addEventListener('focusin', (event) => {
                if (event.target !== document.body && !this.$el.contains(event.target)) {
                    this.previous = event.target;
                }
            });
            // Fechado noutra aba: o evento `storage` fecha este também.
            window.addEventListener('storage', (event) => {
                if (event.key === key() || event.key === null) {
                    this.closed = read();
                }
            });
            this.$watch('kinds', () => {
                this.track();
                this.sync();
            });
            // Altura que o toast ocupa a partir da borda de baixo: o scroll-padding-bottom a desconta, e o foco por Tab não fica sob ele (app.css).
            new ResizeObserver(() => this.measure()).observe(this.$el);
            this.track();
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

        get noticeText() {
            return NOTICE_TEXT[this.notice] ?? '';
        },

        get whatsappText() {
            return whatsappText(alertState().down);
        },

        // A queda que o toast mostrou acabou: o aviso entra no lugar dele (nunca por cima de outro toast) e sai em 4 s.
        track() {
            const state = alertState();
            const { appeared, recovered } = toastRecovery(this.appeared, this.kinds, state, state.phase);

            this.appeared = appeared;

            if (this.kinds.length > 0) {
                this.hideNotice();
            } else if (recovered.length > 0) {
                this.hideNotice();
                this.notice = recovered[0];
                status().textContent = this.noticeText;
                this.noticeTimer = setTimeout(() => {
                    this.hideNotice();
                    this.sync();
                }, NOTICE_MS);
            }
        },

        hideNotice() {
            clearTimeout(this.noticeTimer);
            this.notice = null;
            status().textContent = '';
        },

        measure() {
            const root = this.$el;
            const covered = root.matches(':popover-open') ? Math.max(0, window.innerHeight - root.getBoundingClientRect().top) : 0;

            document.documentElement.style.setProperty('--alert-toast-h', `${covered}px`);
        },

        // Camada superior (`popover`): fica acima do toast do Flux e de diálogos que abrem depois; sem nada a mostrar, fecha.
        sync() {
            const root = this.$el;

            if (typeof root.showPopover !== 'function') {
                return;
            }

            if (this.kinds.length === 0 && this.notice === null) {
                root.matches(':popover-open') && root.hidePopover();
                this.measure();
            } else if (!root.matches(':popover-open')) {
                root.showPopover();
                this.measure();
                document.dispatchEvent(new CustomEvent('alert-toast-show'));
            }
        },

        close(kind) {
            this.closed = closedAfter(this.closed, kind, alertState(), Date.now());

            try {
                window.localStorage.setItem(key(), JSON.stringify(this.closed));
            } catch {
                // sem armazenamento: o fechar vale só enquanto a aba não recarrega
            }

            // O botão some com o toast: o foco volta a onde a pessoa estava e, sem isso, vai para o conteúdo (em vez de cair no início da página).
            returnFocusTarget(this.previous, this.$el, document.getElementById('conteudo'))?.focus({ preventScroll: true });
        },
    }));
});
