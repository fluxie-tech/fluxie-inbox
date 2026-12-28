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

/** O texto do aviso: com o próprio navegador sem rede a causa não é o reinício do sistema. */
export function restartMessage(online) {
    return online ? 'Reiniciando o sistema. A página volta sozinha.' : 'Sem conexão. A página volta sozinha.';
}

/** O texto da faixa; vazio = sem atualização. */
export function updateText(state, seconds) {
    if (state === 'running') {
        return 'Atualização do sistema em andamento. Pode continuar usando.';
    }

    if (state !== 'restarting') {
        return '';
    }

    return seconds > 0 ? `O sistema reinicia em ${seconds} s. Termine o que está fazendo.` : 'O sistema vai reiniciar a qualquer momento.';
}

/**
 * Controla o ciclo do reinício. `failed()` só confirma a queda (o `/up` não responde) antes de mostrar o aviso: um tropeço de rede
 * não recarrega nem perde o rascunho. Com a queda confirmada, a cada ciclo reexibe o aviso (um `wire:navigate` pode escondê-lo) e,
 * quando o `/up` responde, recarrega uma única vez. Com o `/up` respondendo (falha passageira) a ação se perdeu: `notify` avisa.
 * `watch()` (reinício anunciado) consulta o `/up` sem esperar uma ação falhar: o aviso só cobre a tela quando o app cai de fato, porque o
 * Coolify baixa a imagem nova com o app ainda no ar.
 */
export function createRestartGuard({ checkUp, reload, show, schedule, notify }) {
    let state = 'idle';
    let inFlight = false;
    let reloading = false;
    let watching = false;

    const look = async () => {
        if (!watching || state === 'down') {
            return;
        }

        if (state === 'idle' && !(await checkUp()) && state === 'idle' && watching) {
            state = 'down';
            tick();

            return;
        }

        schedule(look, 2000);
    };

    const tick = async () => {
        if (inFlight || reloading) {
            return;
        }

        inFlight = true;

        try {
            show();
        } catch {
            // Falha ao exibir o aviso não pode parar o ciclo: a próxima volta tenta de novo e o recarregamento não depende dele.
        }

        let up = false;

        try {
            up = await checkUp();
        } catch {
            // Sem resposta: segue como se o sistema ainda estivesse fora.
        } finally {
            inFlight = false;
        }

        if (up && !reloading) {
            reloading = true;
            reload();

            return;
        }

        schedule(tick, 3000);
    };

    return {
        watch() {
            if (!watching) {
                watching = true;
                look();
            }
        },
        unwatch() {
            watching = false;
        },
        async failed() {
            if (state !== 'idle') {
                return;
            }

            state = 'checking';

            if (await checkUp()) {
                state = 'idle';
                notify();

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
        const status = document.querySelector('[data-restart-status]');

        if (!overlay) {
            return;
        }

        const text = restartMessage(navigator.onLine);

        overlay.querySelector('[data-restart-text]').textContent = text;
        overlay.removeAttribute('hidden');

        if (!overlay.matches(':popover-open')) {
            overlay.showPopover();
        }

        // O restante da página fica inerte (o foco não chega atrás do aviso); a página recarrega, então nunca se desfaz. A região
        // de leitura (sempre presente, fora do aviso) recebe o texto depois de o aviso aparecer, só quando muda.
        // O Flux desfaz o `inert` do próprio `ui-sidebar` (controla a barra no celular): nele, os filhos é que ficam inertes.
        for (const element of document.body.children) {
            for (const target of element.localName === 'ui-sidebar' ? element.children : [element]) {
                target.inert = target !== overlay && target !== status;
            }
        }

        if (status && status.textContent !== text) {
            status.textContent = text;
        }
    };

    const notify = () => window.Flux?.toast({ variant: 'warning', text: 'A ação não terminou. Tente de novo.', duration: 6000 });

    const guard = createRestartGuard({ checkUp, reload: () => window.location.reload(), show, notify, schedule: setTimeout });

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
        window.Alpine.data('updateBanner', () => ({
            state: 'idle',
            seconds: 0,
            channel: null,
            timer: null,

            init() {
                this.onUpdate = (event) => this.set(event?.state, Number(event?.seconds) || 0);
                this.channel = window.Echo?.private('inbox') ?? null;
                this.channel?.listen('.system.update', this.onUpdate);
                this.set(this.$el.dataset.state, Number(this.$el.dataset.seconds) || 0);
            },
            destroy() {
                clearInterval(this.timer);
                this.channel?.stopListening('.system.update', this.onUpdate);
            },
            get visible() {
                return this.text !== '';
            },
            get text() {
                return updateText(this.state, this.seconds);
            },
            // Sem os segundos: o leitor de tela falaria a cada um.
            get announcement() {
                return this.state === 'restarting' ? 'O sistema reinicia em instantes. Termine o que está fazendo.' : updateText(this.state, 0);
            },
            set(state, seconds) {
                clearInterval(this.timer);
                this.state = state;
                this.seconds = seconds;

                if (state !== 'restarting') {
                    guard.unwatch();

                    return;
                }

                const end = Date.now() + seconds * 1000;
                const count = () => {
                    this.seconds = Math.max(0, Math.ceil((end - Date.now()) / 1000));

                    if (this.seconds === 0) {
                        clearInterval(this.timer);
                        guard.watch();
                    }
                };

                this.timer = setInterval(count, 1000);
                count();
            },
        }));

        window.Alpine.data('updateConfirm', () => ({
            init() {
                this.$nextTick(() => this.$el.querySelector('input')?.focus());
            },
        }));
    });
}
