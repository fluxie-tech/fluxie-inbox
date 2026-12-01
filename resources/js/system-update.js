// Reinício do sistema (Atualizar ou reinício do Coolify): o app some por alguns minutos e a próxima chamada do Livewire recebe
// 502/503/504, o "404 page not found" do proxy (text/plain) ou falha de rede. Em vez do modal de erro do Livewire, mostra o aviso
// calmo (`data-restart-overlay`, em todas as telas logadas) e, quando o `/up` responde, recarrega a página uma vez (os assets
// podem ser de outra versão).

/** O app está subindo? O 404 do próprio app vem em HTML/JSON; o do proxy, em text/plain. */
export function isComingUp(status, contentType) {
    if (status === 404) {
        return !/^(text\/html|application\/json)/i.test(contentType ?? '');
    }

    return [0, 502, 503, 504].includes(status);
}

/**
 * Controla o ciclo do reinício. `failed()` só confirma a queda (o `/up` não responde) antes de mostrar o aviso: um tropeço de rede
 * não recarrega nem perde o rascunho. Com a queda confirmada, a cada ciclo reexibe o aviso (um `wire:navigate` pode escondê-lo) e,
 * quando o `/up` responde, recarrega uma única vez.
 */
export function createRestartGuard({ checkUp, reload, show, schedule }) {
    let state = 'idle';
    let inFlight = false;
    let reloading = false;

    const tick = async () => {
        if (inFlight || reloading) {
            return;
        }

        inFlight = true;
        show();
        const up = await checkUp();
        inFlight = false;

        if (up && !reloading) {
            reloading = true;
            reload();

            return;
        }

        schedule(tick, 3000);
    };

    return {
        async failed() {
            if (state !== 'idle') {
                return;
            }

            state = 'checking';

            if (await checkUp()) {
                state = 'idle';

                return;
            }

            state = 'down';
            tick();
        },
    };
}

if (typeof document !== 'undefined') {
    const checkUp = async () => {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 5000);

        try {
            return (await fetch('/up', { cache: 'no-store', signal: controller.signal })).ok;
        } catch {
            return false;
        } finally {
            clearTimeout(timeout);
        }
    };

    const show = () => {
        const overlay = document.querySelector('[data-restart-overlay]');

        overlay?.removeAttribute('hidden');

        if (overlay && !overlay.matches(':popover-open')) {
            overlay.showPopover();
        }
    };

    const guard = createRestartGuard({ checkUp, reload: () => window.location.reload(), show, schedule: setTimeout });

    document.addEventListener('livewire:init', () => {
        window.Livewire.interceptRequest(({ onError, onFailure }) => {
            onFailure(() => guard.failed());
            onError(({ response, preventDefault }) => {
                if (isComingUp(response.status, response.headers.get('content-type'))) {
                    preventDefault();
                    guard.failed();
                }
            });
        });
    });

    document.addEventListener('alpine:init', () => {
        // Ao abrir a confirmação, o foco vai para o campo da palavra (o botão que abriu sumiu com o morph).
        window.Alpine.data('updateConfirm', () => ({
            init() {
                this.$nextTick(() => this.$el.querySelector('input')?.focus());
            },
        }));
    });
}
