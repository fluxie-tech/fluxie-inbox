// O toast de uma ação de nota ou etiqueta espera a View Transition acabar: um popover aberto com conteúdo faz o Livewire pular a transição.
// A Fila não entra aqui: ela desliza por FLIP (queue-flip.js), sem View Transition, e o toast dela só espera, até ~100 ms, se houver nota ou chip à vista (DESIGN.md, Motion).

const state = { inflight: 0, active: 0 };

/** Resolve quando a requisição respondeu e a transição, se veio, acabou. Sem resposta ainda, espera até o teto de segurança `ceiling`
 *  (a lentidão do servidor não conta contra o toast). Respondida e sem transição começando em `grace`, libera; começada, espera o fim
 *  (`quiet` de silêncio) com o teto `activeCeiling` contado do início da transição. */
export async function whenSettled(current, { quiet = 80, grace = 100, ceiling = 8000, activeCeiling = 3000, poll = 30 } = {}) {
    const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
    let end = Date.now() + ceiling;
    let started = false;
    let idleSince = null;

    while (Date.now() < end) {
        if (! started && current.active) {
            started = true;
            end = Date.now() + activeCeiling;
        }

        if (current.inflight || current.active) {
            idleSince = null;
        } else {
            idleSince ??= Date.now();
            if (Date.now() - idleSince >= (started ? quiet : grace)) return;
        }

        await sleep(poll);
    }
}

/** O clique numa ação do toast (Desfazer) fecha o toast na hora: o Flux só o fecha depois da requisição, e um popover aberto faz o Livewire pular a transição. */
export function closeActedToast(target) {
    target?.closest?.('[data-flux-toast-action-button]')?.closest('[data-flux-toast-dialog]')?._closeable?.close();
}

/** Algum alvo de transição à vista que um aviso de ação possa mover? Fora a coluna da conversa (sempre existe) e as bolhas novas (só chegada
 *  de mensagem anima). No celular com a conversa aberta a Fila está escondida: não há o que esperar. */
export function hasVisibleTarget(nodes) {
    return nodes.some((el) => el.id !== 'conversa' && ! el.getAttribute('wire:transition')?.startsWith('message-') && el.getClientRects().length > 0);
}

/** Hook `commit` do Livewire: conta a requisição até o `respond`, que roda em todo fim (sucesso, superada, skip, cancelada, erro, falha de rede). */
export function countRequest(current) {
    return ({ respond }) => {
        current.inflight += 1;
        respond(() => { current.inflight -= 1; });
    };
}

if (typeof document !== 'undefined' && typeof document.startViewTransition === 'function') {
    const original = document.startViewTransition.bind(document);

    document.startViewTransition = (arg) => {
        const transition = original(arg);

        state.active += 1;
        transition.finished.catch(() => {}).finally(() => { state.active -= 1; });

        return transition;
    };

    const hookCommit = () => window.Livewire.hook('commit', countRequest(state));
    window.Livewire ? hookCommit() : document.addEventListener('livewire:init', hookCommit, { once: true });

    // Depois do botão (o evento do Desfazer já saiu dele); o Flux fecha de novo quando a requisição acaba, sem efeito.
    document.addEventListener('click', (event) => closeActedToast(event.target));

    const released = new WeakSet();

    window.addEventListener('toast-show', (event) => {
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        // Sem nada para animar na tela, em reduced-motion, com a aba escondida ou já solto: abre na hora.
        if (released.has(event) || reduced || document.hidden || ! hasVisibleTarget([...document.querySelectorAll('[wire\\:transition]')]) || (! state.inflight && ! state.active)) return;

        event.stopImmediatePropagation();
        whenSettled(state).then(() => {
            const again = new CustomEvent('toast-show', { detail: event.detail });
            released.add(again);
            document.dispatchEvent(again);
        });
    }, true);
}
