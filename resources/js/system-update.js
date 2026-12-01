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

if (typeof document !== 'undefined') {
    let watching = false;

    const watchUp = () => {
        if (watching) {
            return;
        }

        watching = true;
        const timer = setInterval(async () => {
            try {
                const response = await fetch('/up', { cache: 'no-store' });

                if (response.ok) {
                    clearInterval(timer);
                    window.location.reload();
                }
            } catch {
                // Ainda sem rede: tenta de novo no próximo ciclo.
            }
        }, 3000);
    };

    const show = () => {
        document.querySelector('[data-restart-overlay]')?.removeAttribute('hidden');
        watchUp();
    };

    document.addEventListener('livewire:init', () => {
        window.Livewire.interceptRequest(({ onError, onFailure }) => {
            onFailure(show);
            onError(({ response, preventDefault }) => {
                if (isComingUp(response.status, response.headers.get('content-type'))) {
                    preventDefault();
                    show();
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
