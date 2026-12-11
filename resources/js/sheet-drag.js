// Arrastar a folha (modais e painel de detalhes, classe `sheet`) para baixo fecha. Só no toque, só pela faixa da alça no topo: o conteúdo continua rolando.
// Os modais fecham pelo mesmo `cancel` do Esc (a guarda do texto digitado em inbox-modal.js vale); o painel de detalhes recebe o evento `sheet-close`.

const HANDLE = 32; // altura da faixa da alça, em px
const CLOSE_RATIO = 0.25; // passou de 25 % da altura: fecha
const FLICK_MIN = 40; // gesto rápido só conta depois de 40 px
const FLICK_SPEED = 0.5; // px/ms
const ANIMATION = 200; // ms
const BELOW_LG = '(width < 64rem)';

/** Soltou a folha: fecha se passou do limite de distância ou foi um gesto rápido; senão volta ao lugar. */
export function dragOutcome({ distance, height, elapsed }) {
    if (distance <= 0) return 'back';
    if (distance >= height * CLOSE_RATIO) return 'close';

    return distance >= FLICK_MIN && distance / Math.max(elapsed, 1) >= FLICK_SPEED ? 'close' : 'back';
}

/** Pede o fechamento como o Esc: dispara o `cancel` e só fecha se ninguém o barrou (texto digitado). */
export function requestClose(dialog) {
    const event = new Event('cancel', { cancelable: true });

    dialog.dispatchEvent(event);
    if (event.defaultPrevented) return false;

    dialog.close();

    return true;
}

// Sem `document` (testes em node) o ouvinte não roda.
if (typeof document !== 'undefined') {
    let drag = null;

    const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

    // Segura o gesto: sem isto o navegador o toma para rolar a página e cancela o ponteiro.
    const hold = (event) => { if (drag && event.cancelable) event.preventDefault(); };

    const move = (sheet, y, animate) => {
        sheet.style.transition = animate && ! reduced() ? `transform ${ANIMATION}ms ease-out` : 'none';
        sheet.style.transform = y === null ? '' : `translateY(${y}px)`;
    };

    const settle = () => {
        document.removeEventListener('pointermove', onMove);
        document.removeEventListener('pointerup', onEnd);
        document.removeEventListener('pointercancel', onEnd);
        document.removeEventListener('touchmove', hold);
    };

    function onMove(event) {
        if (event.pointerId !== drag.id) return;

        drag.distance = Math.max(0, event.clientY - drag.startY);
        move(drag.sheet, drag.distance, false);
    }

    async function onEnd(event) {
        if (event.pointerId !== drag.id) return;

        const { sheet, height, distance, startT } = drag;
        const outcome = event.type === 'pointercancel' ? 'back' : dragOutcome({ distance, height, elapsed: event.timeStamp - startT });

        drag = null;
        settle();

        if (outcome === 'close') {
            move(sheet, height, true);
            await wait(reduced() ? 0 : ANIMATION);

            const closed = sheet.tagName === 'DIALOG' ? requestClose(sheet) : sheet.dispatchEvent(new CustomEvent('sheet-close', { cancelable: true }));

            if (closed) {
                move(sheet, null, false);

                return;
            }
        }

        move(sheet, null, true);
        await wait(reduced() ? 0 : ANIMATION);
        sheet.style.transition = '';
    }

    document.addEventListener('pointerdown', (event) => {
        if (drag || event.pointerType !== 'touch' || ! event.isPrimary || ! window.matchMedia(BELOW_LG).matches) return;

        const sheet = event.target.closest?.('.sheet');

        if (! sheet || sheet.scrollTop > 0 || event.clientY - sheet.getBoundingClientRect().top > HANDLE) return;
        if (event.target.closest('button, a, input, textarea, select, [role=button]')) return;

        drag = { sheet, id: event.pointerId, startY: event.clientY, startT: event.timeStamp, height: sheet.offsetHeight, distance: 0 };

        document.addEventListener('pointermove', onMove);
        document.addEventListener('pointerup', onEnd);
        document.addEventListener('pointercancel', onEnd);
        document.addEventListener('touchmove', hold, { passive: false });
    });
}
