// Duas regras das View Transitions da Fila (decisões do dono, tarefa 7 do plano de microinterações):
// 1. só os cards à vista (mais uma margem) recebem nome: os de fora trocam sem animar, e a captura não cresce com a lista;
// 2. o toast de uma ação espera a transição acabar: um popover aberto com conteúdo faz o Livewire pular a transição.

const MARGIN = 160;
const state = { inflight: 0, active: 0 };

export function isNear(rect, area, margin = MARGIN) {
    return rect.bottom > area.top - margin && rect.top < area.bottom + margin;
}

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

/** Só mexe nos cards que o Livewire já nomeou (a transição vem da Fila): em transição de outro componente (chip, nota) os cards ficam como estão.
 *  Lê todos os retângulos antes de escrever qualquer nome: ler e escrever alternados força um layout por card. */
export function nameNodes(allNodes, area) {
    const nodes = allNodes.filter((el) => el.style.viewTransitionName);
    const near = nodes.map((el) => isNear(el.getBoundingClientRect(), area));

    nodes.forEach((el, i) => {
        el.style.viewTransitionName = near[i] ? el.getAttribute('wire:transition') : 'none';
    });
}

/** O clique numa ação do toast (Desfazer) fecha o toast na hora: o Flux só o fecha depois da requisição, e um popover aberto faz o Livewire pular a transição. */
export function closeActedToast(target) {
    target?.closest?.('[data-flux-toast-action-button]')?.closest('[data-flux-toast-dialog]')?._closeable?.close();
}

/** Depois da transição, tira os nomes que o guarda pôs (o Livewire limpa só os dele). */
export function clearNames(nodes) {
    nodes.forEach((el) => { el.style.viewTransitionName = ''; });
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

const queueCards = () => [...document.querySelectorAll('.vt-queue-list [wire\\:transition]')];

function nameOnlyVisible() {
    const area = document.querySelector('.vt-queue-list')?.getBoundingClientRect();
    if (! area) return;

    nameNodes(queueCards(), area);
}

if (typeof document !== 'undefined' && typeof document.startViewTransition === 'function') {
    const original = document.startViewTransition.bind(document);

    // O Livewire nomeia todo [wire:transition] antes de chamar e de novo dentro do update; aqui o nome dos cards longe vira none nos dois momentos.
    document.startViewTransition = (arg) => {
        nameOnlyVisible();

        // O Livewire tenta primeiro a forma com objeto e, se o navegador a recusa, a com função: cada uma é repassada na mesma forma.
        const wrap = (update) => async () => {
            await update?.();
            nameOnlyVisible();
        };
        const transition = typeof arg === 'function' ? original(wrap(arg)) : original({ ...arg, update: wrap(arg.update) });

        state.active += 1;
        transition.finished.catch(() => {}).finally(() => { state.active -= 1; if (! state.active) clearNames(queueCards()); });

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
