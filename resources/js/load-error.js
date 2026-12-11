// Falha de carregamento (500 ou sem rede) numa ação do Livewire: troca o aviso padrão por um estado de erro
// dentro do componente, sem tocar nos campos. "Tentar de novo" só faz $refresh: nunca repete a ação que falhou.
// O 419 e o 422 seguem o caminho do Livewire (sessão expirada, erro de validação).

/** Mostra o estado de erro? failed = sem resposta (rede caída); poll = só atualização automática, que não incomoda. */
export function showsLoadError({ status = null, failed = false, poll = false } = {}) {
    if (poll) {
        return false;
    }

    return failed || (typeof status === 'number' && status >= 500);
}

const isPoll = (message) => [...message.actions].every((action) => action.metadata?.type === 'poll');

function show(component) {
    const template = document.querySelector('template[data-load-error-template]');
    const root = component?.el;

    if (!template || !root || root.querySelector(':scope > [data-load-error]')) {
        return;
    }

    const box = template.content.firstElementChild.cloneNode(true);

    box.querySelector('[data-load-error-retry]').addEventListener('click', () => {
        box.remove();
        component.$wire.$refresh();
    });
    root.prepend(box);
    box.querySelector('[data-load-error-retry]').focus({ preventScroll: true });
}

if (typeof document !== 'undefined') {
    document.addEventListener('livewire:init', () => {
        window.Livewire.interceptMessage(({ message, onError, onFailure }) => {
            onError(({ response, preventDefault }) => {
                if (showsLoadError({ status: response.status, poll: isPoll(message) })) {
                    preventDefault();
                    show(message.component);
                }
            });
            onFailure(() => {
                if (showsLoadError({ failed: true, poll: isPoll(message) })) {
                    show(message.component);
                }
            });
        });
    });
}
