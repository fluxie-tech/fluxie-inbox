// Duas regras das View Transitions da Fila (decisões do dono, tarefa 7 do plano de microinterações):
// 1. só os cards à vista (mais uma margem) recebem nome: os de fora trocam sem animar, e a captura não cresce com a lista;
// 2. o toast de uma ação espera a transição acabar: um popover aberto com conteúdo faz o Livewire pular a transição.

const MARGIN = 160;
const state = { inflight: 0, active: 0 };

export function isNear(rect, area, margin = MARGIN) {
    return rect.bottom > area.top - margin && rect.top < area.bottom + margin;
}

/** Resolve quando nenhuma requisição do Livewire nem transição está em curso (e segue assim por `quiet`), ou no teto.
 *  O teto `ceiling` vale até a transição começar; começada, o teto passa a contar dali (`activeCeiling`). */
export async function whenSettled(current, { quiet = 80, ceiling = 1500, activeCeiling = 3000, poll = 30 } = {}) {
    const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
    const idle = () => ! current.inflight && ! current.active;
    let end = Date.now() + ceiling;
    let started = false;

    while (Date.now() < end) {
        if (! started && current.active) {
            started = true;
            end = Date.now() + activeCeiling;
        }

        if (idle()) {
            await sleep(quiet);
            if (idle()) return;
        } else {
            await sleep(poll);
        }
    }
}

/** Lê todos os retângulos antes de escrever qualquer nome: ler e escrever alternados força um layout por card. */
export function nameNodes(nodes, area) {
    const near = nodes.map((el) => isNear(el.getBoundingClientRect(), area));

    nodes.forEach((el, i) => {
        el.style.viewTransitionName = near[i] ? el.getAttribute('wire:transition') : 'none';
    });
}

/** Hook `commit` do Livewire: conta a requisição até o `respond`, que roda em todo fim (sucesso, superada, skip, cancelada, erro, falha de rede). */
export function countRequest(current) {
    return ({ respond }) => {
        current.inflight += 1;
        respond(() => { current.inflight -= 1; });
    };
}

function nameOnlyVisible() {
    const area = document.querySelector('.vt-queue-list')?.getBoundingClientRect();
    if (! area) return;

    nameNodes([...document.querySelectorAll('.vt-queue-list [wire\\:transition]')], area);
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
        transition.finished.catch(() => {}).finally(() => { state.active -= 1; });

        return transition;
    };

    const hookCommit = () => window.Livewire.hook('commit', countRequest(state));
    window.Livewire ? hookCommit() : document.addEventListener('livewire:init', hookCommit, { once: true });

    const released = new WeakSet();

    window.addEventListener('toast-show', (event) => {
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        // Sem nada para animar na tela, em reduced-motion, com a aba escondida ou já solto: abre na hora.
        if (released.has(event) || reduced || document.hidden || ! document.querySelector('[wire\\:transition]') || (! state.inflight && ! state.active)) return;

        event.stopImmediatePropagation();
        whenSettled(state).then(() => {
            const again = new CustomEvent('toast-show', { detail: event.detail });
            released.add(again);
            document.dispatchEvent(again);
        });
    }, true);
}
