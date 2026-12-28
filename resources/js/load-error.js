// Falha de carregamento (500 ou sem rede) numa ação do Livewire: troca o aviso padrão por um estado de erro
// dentro do componente, sem tocar nos campos. "Tentar de novo" só faz $refresh: nunca repete a ação que falhou.
// O 422 segue o caminho do Livewire (erro de validação). O 419 (sessão expirada) também, mas com a pergunta em português.
// Sem o <template> do aviso na página (Acesso, erros) o erro segue o tratamento padrão; com o aviso de reinício do sistema
// (system-update.js) presente, as quedas que ele cobre (502/503/504, 404 do proxy, rede) ficam com ele.

import { isComingUp } from './system-update.js';

/** Mostra o estado de erro? failed = sem resposta (rede caída); poll = só atualização automática, que não incomoda. */
export function showsLoadError({ status = null, failed = false, poll = false, contentType = null, hasTemplate = true, hasRestartOverlay = false } = {}) {
    if (poll || !hasTemplate || (hasRestartOverlay && (failed || isComingUp(status, contentType)))) {
        return false;
    }

    return failed || (typeof status === 'number' && status >= 500);
}

/** Atualização automática que recebeu 500 (o banco cai antes do app ao reiniciar): sem isto o Livewire abre a página de erro por cima da tela. */
export function silencesError({ status = null, poll = false } = {}) {
    return poll && typeof status === 'number' && status >= 500;
}

const page = () => ({
    hasTemplate: !!document.querySelector('template[data-load-error-template]'),
    hasRestartOverlay: !!document.querySelector('[data-restart-overlay]'),
});

let sessionExpired = false;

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
        // O botão some: terminado o refresh, o foco vai para o próprio componente (não para o body). Se falhar de novo, o aviso devolve o foco ao botão.
        component.$wire.$refresh().then(() => {
            if (!root.isConnected || root.querySelector(':scope > [data-load-error]')) {
                return;
            }

            root.tabIndex = -1; // o morph tira o atributo, que o servidor não conhece
            root.style.outline = 'none';
            root.focus({ preventScroll: true });
        }, () => {}); // a falha já é tratada pelo aviso
    });
    root.prepend(box);
    box.querySelector('[data-load-error-retry]').focus({ preventScroll: true });
}

if (typeof document !== 'undefined') {
    document.addEventListener('livewire:init', () => {
        window.Livewire.interceptMessage(({ message, onError, onFailure }) => {
            onError(({ response, preventDefault }) => {
                // No lugar do confirm() em inglês do Livewire; uma pergunta só, mesmo com várias mensagens na requisição.
                if (response.status === 419) {
                    preventDefault();
                    if (!sessionExpired) {
                        sessionExpired = true;
                        window.confirm('Esta página expirou.\nQuer recarregar a página?') && window.location.reload();
                    }

                    return;
                }

                if (silencesError({ status: response.status, poll: isPoll(message) })) {
                    preventDefault();

                    return;
                }

                if (showsLoadError({ status: response.status, contentType: response.headers.get('content-type'), poll: isPoll(message), ...page() })) {
                    preventDefault();
                    show(message.component);
                }
            });
            onFailure(() => {
                if (showsLoadError({ failed: true, poll: isPoll(message), ...page() })) {
                    show(message.component);
                }
            });
        });
    });
}
