// A Fila desliza por FLIP (flip.js), sem View Transition: o clique num card que corre continua clicável e uma mudança no meio parte da posição visual.
// O servidor decide SE anima (`Queue::$animate`: 1 a 20 mudanças no desenho); aqui ficam o QUANDO (sem reduced-motion e com a aba à vista) e o QUÊ
// (os cards a até 160 px da área visível e o divisor "Já respondidos"; os da aba Encerrados e os longe trocam secos).
// O que sai deixa um fantasma (clone inerte, na camada `[data-queue-ghosts]` da lista) que encolhe e esmaece; o que entra faz o inverso.
import { isNear, slide } from './flip.js';
import { fastMotion, reducedMotion } from './motion.js';

const QUEUE = 'inbox.queue';
const ITEMS = '.queue-list .queue-card:not([data-card="closed"]), .queue-list > h2';

export const shouldAnimate = ({ animate, reduced, hidden }) => animate === true && ! reduced && ! hidden;

/** O topo visual (com a animação em curso aplicada) dos itens perto da área; os longe ficam fora do mapa e não deslizam. */
export function measureNear(items, area) {
    const rects = items.map((el) => el.getBoundingClientRect());

    return new Map(items.flatMap((el, i) => (isNear(rects[i], area) ? [[el, rects[i].top]] : [])));
}

const items = (root) => [...root.querySelectorAll(ITEMS)];

const GONE = { opacity: 0, transform: 'scaleY(0.6)' };
const HERE = { opacity: 1, transform: 'scaleY(1)' };
// O fantasma nunca pode ser achado pelo que procura `.queue-card`, `[wire:key]` ou o nome do card: perde o que o Livewire, o Alpine, o foco e o leitor de tela lêem.
// `aria-current` fica: o destaque do card aberto é CSS sobre ele, e a camada é `aria-hidden`.
const LOOKUPS = /^(wire:|x-|@|:|id$|aria-(?!current$)|data-testid$)/;

/** O clone do card no lugar antigo (`top` dentro da lista), inerte e sem clique: a camada de fantasmas é `wire:ignore`, o Livewire não o toca. */
export function ghostOf(card, top) {
    const ghost = card.cloneNode(true);

    [ghost, ...ghost.querySelectorAll('*')].forEach((node) => [...node.attributes].forEach(({ name }) => LOOKUPS.test(name) && node.removeAttribute(name)));
    ghost.classList.replace('queue-card', 'queue-card-ghost');
    ghost.inert = true;
    Object.assign(ghost.style, { position: 'absolute', top: top + 'px', left: '0', pointerEvents: 'none' });

    return ghost;
}

/** Os fantasmas entram na camada de uma vez (um layout só), encolhem e esmaecem e se removem no fim ou se a animação for cancelada (a rodada seguinte). */
function leave(layer, ghosts, motion) {
    layer.append(...ghosts);

    return ghosts.map((ghost) => {
        const animation = ghost.animate([HERE, GONE], { ...motion, fill: 'forwards' });

        ['finish', 'cancel'].forEach((type) => animation.addEventListener(type, () => ghost.remove()));

        return animation;
    });
}

/** Os itens novos (sem topo antes) e perto da área aparecem do tamanho reduzido ao inteiro; os que só ficaram perto não são novos. */
export function enter(elements, before, area, motion = fastMotion()) {
    return elements.filter((el) => ! before.has(el) && isNear(el.getBoundingClientRect(), area)).map((el) => el.animate([GONE, HERE], motion));
}

if (typeof window !== 'undefined') {
    let round = null;
    let running = [];

    const hook = () => {
        // No `morph` o snapshot novo já foi mesclado (`$wire.animate` vale a resposta) e o DOM ainda é o antigo.
        window.Livewire.hook('morph', ({ el, component }) => {
            // O morph de outro componente (a conversa, um filtro) pode chegar entre o `morph` e o `morphed` da Fila: não mexe no que ela mediu.
            if (component.name !== QUEUE) return;

            const list = el.querySelector('.queue-list');
            // Lista sem caixa (a Fila escondida no celular com a conversa aberta): todos os retângulos valem 0 e contariam como perto.
            const hidden = document.hidden || list?.getClientRects().length === 0;
            const animate = shouldAnimate({ animate: component.$wire?.animate, reduced: reducedMotion(), hidden });

            // Uma troca seca no meio de uma animação a encerra: o fantasma e o deslize não ficam para trás.
            if (! (list && animate)) {
                running.forEach((animation) => animation.cancel());
                running = [];
            }

            const all = items(el);
            round = list && animate ? { list, all: new Set(all), first: measureNear(all, list.getBoundingClientRect()) } : null;
        });

        window.Livewire.hook('morphed', ({ el, component }) => {
            if (component.name !== QUEUE || round === null) return;

            const { first, all, list } = round;
            const now = items(el);
            const layer = list.querySelector('[data-queue-ghosts]');
            round = null;
            // O morph tira o card com chave sem avisar o `morph.removing` (troca de lugar com o vizinho): o que saiu é o medido que já não está no DOM.
            const area = list.getBoundingClientRect();
            const motion = fastMotion();
            // A origem se mede aqui, depois do morph: o navegador ajusta o scrollTop quando um card acima da vista sai (scroll anchoring).
            const origin = area.top - list.scrollTop;
            const ghosts = layer ? [...first].filter(([card]) => ! card.isConnected).map(([card, top]) => ghostOf(card, top - origin)) : [];
            running = [...(ghosts.length ? leave(layer, ghosts, motion) : []), ...slide(now, first, running, motion), ...enter(now, all, area, motion)];
        });
    };

    window.Livewire ? hook() : document.addEventListener('livewire:init', hook, { once: true });
}
