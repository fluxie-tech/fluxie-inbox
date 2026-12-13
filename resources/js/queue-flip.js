// A Fila desliza por FLIP (flip.js), sem View Transition: o clique num card que corre continua clicável e uma mudança no meio parte da posição visual.
// O servidor decide SE anima (`Queue::$animate`: 1 a 20 mudanças no desenho); aqui ficam o QUANDO (sem reduced-motion e com a aba à vista) e o QUÊ
// (os cards a até 160 px da área visível e o divisor "Já respondidos"; os da aba Encerrados e os longe trocam secos).
import { isNear, slide } from './flip.js';
import { reducedMotion } from './motion.js';

const QUEUE = 'inbox.queue';
const ITEMS = '.queue-list .queue-card:not([data-card="closed"]), .queue-list > h2';

export const shouldAnimate = ({ animate, reduced, hidden }) => animate === true && ! reduced && ! hidden;

/** O topo visual (com a animação em curso aplicada) dos itens perto da área; os longe ficam fora do mapa e não deslizam. */
export function measureNear(items, area) {
    const rects = items.map((el) => el.getBoundingClientRect());

    return new Map(items.flatMap((el, i) => (isNear(rects[i], area) ? [[el, rects[i].top]] : [])));
}

const items = (root) => [...root.querySelectorAll(ITEMS)];

if (typeof window !== 'undefined') {
    let first = null;
    let running = [];

    const hook = () => {
        // No `morph` o snapshot novo já foi mesclado (`$wire.animate` vale a resposta) e o DOM ainda é o antigo.
        window.Livewire.hook('morph', ({ el, component }) => {
            // O morph de outro componente (a conversa, um filtro) pode chegar entre o `morph` e o `morphed` da Fila: não mexe no que ela mediu.
            if (component.name !== QUEUE) return;

            const list = el.querySelector('.queue-list');
            const animate = shouldAnimate({ animate: component.$wire?.animate, reduced: reducedMotion(), hidden: document.hidden });

            first = list && animate ? measureNear(items(el), list.getBoundingClientRect()) : null;
        });

        window.Livewire.hook('morphed', ({ el, component }) => {
            if (component.name !== QUEUE || first === null) return;

            const measured = first;
            first = null;
            running = slide(items(el), measured, running);
        });
    };

    window.Livewire ? hook() : document.addEventListener('livewire:init', hook, { once: true });
}
