// FLIP genérico (First, Last, Invert, Play): mede o topo das linhas antes de o DOM mudar e, depois, desliza cada uma do lugar antigo ao novo.
// É WAAPI, só transform: não bloqueia clique, tecla nem rolagem. Cada tela decide QUANDO animar; aqui fica o COMO.
import { fastMotion } from './motion.js';

const MARGIN = 160;

/** O retângulo está a até `margin` px da área visível? Cards longe trocam secos: a medição e a animação não crescem com a lista. */
export function isNear(rect, area, margin = MARGIN) {
    return rect.bottom > area.top - margin && rect.top < area.bottom + margin;
}

/** O topo visual de cada elemento (com a animação em curso aplicada). Lê todos os retângulos antes de a tela escrever qualquer estilo. */
export function measureTops(elements) {
    return new Map(elements.map((el) => [el, el.getBoundingClientRect().top]));
}

/** Desliza cada elemento do topo medido (`first`) ao lugar atual e devolve as animações. As `running` (da rodada anterior) saem antes de medir o
 *  lugar novo: o "primeiro" já foi medido com elas aplicadas, então a nova animação parte da posição visual (retarget). Elemento sem topo
 *  medido (novo) e deslocamento menor que 1 px não animam. */
export function slide(elements, first, running = [], { duration, easing } = fastMotion()) {
    running.forEach((animation) => animation.cancel());
    const measured = elements.filter((el) => first.has(el));
    // Lê todos os lugares novos antes de criar a primeira animação: ler no meio das escritas força um layout por elemento.
    const tops = measured.map((el) => el.getBoundingClientRect().top);

    return measured.flatMap((el, i) => {
        const delta = first.get(el) - tops[i];

        return Math.abs(delta) < 1 ? [] : [el.animate([{ transform: 'translateY(' + delta + 'px)' }, { transform: 'translateY(0)' }], { duration, easing })];
    });
}
