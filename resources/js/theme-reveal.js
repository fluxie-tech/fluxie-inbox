// Troca de tema em círculo: o tema novo se revela a partir do controle clicado (clip-path no snapshot novo da raiz, CSS em app.css).
// Não mexe nos controles: o Flux guarda `window.Flux.applyAppearance` uma vez, no `alpine:init`, e a chama a cada mudança de `$flux.appearance`
// (rádios de Aparência, menu do usuário, paleta). Aqui essa função é envolvida e, se um clique acabou de acontecer, a troca da classe `dark`
// roda dentro de uma View Transition. Depende de este módulo carregar antes do `alpine:init` (módulo diferido roda antes de `Livewire.start()`).
// Se o Flux mudar a API ou o módulo carregar tarde, nada quebra: sai sem envolver (ou o Flux chama a original) e a troca é seca, sem círculo.
import { reducedMotion } from './motion.js';

const RECENT_MS = 1000; // o clique que causou a troca e o `applyAppearance` do Flux saem quase juntos
const SAME_GESTURE_MS = 50; // o clique que o label repassa ao rádio vem logo atrás do real (e sem posição): vale o primeiro

/**
 * O ponto de onde o círculo cresce e o raio até o canto mais distante da tela. Mouse: onde clicou; teclado (`detail === 0`): o centro do controle.
 *
 * @param {{clientX: number, clientY: number, detail: number}} click
 * @param {{left: number, top: number, width: number, height: number}} rect o controle clicado
 * @param {{width: number, height: number}} view a janela
 */
export function revealOrigin(click, rect, view) {
    const x = click.detail === 0 ? rect.left + rect.width / 2 : click.clientX;
    const y = click.detail === 0 ? rect.top + rect.height / 2 : click.clientY;

    return { x, y, radius: Math.hypot(Math.max(x, view.width - x), Math.max(y, view.height - y)) };
}

/** O círculo da paleta de comandos (sem controle do tema à vista): cresce do centro da tela. */
export function centerOrigin(view) {
    const x = view.width / 2;
    const y = view.height / 2;

    return { x, y, radius: Math.hypot(x, y) };
}

/** Só anima com suporte, sem reduced-motion, com um clique recente e quando o tema efetivo muda de verdade. */
export function shouldReveal({ supported, reduced, recent, wasDark, willBeDark }) {
    return supported && ! reduced && recent && wasDark !== willBeDark;
}

export function installThemeReveal(win, doc) {
    const flux = win.Flux;
    const apply = flux?.applyAppearance;

    if (typeof apply !== 'function') return;

    let origin = null;
    // O tema que já foi aplicado, guardado aqui: a classe `dark` do <html> não serve, o Livewire a apaga a cada `wire:navigate`.
    let dark = doc.documentElement.classList.contains('dark');

    doc.addEventListener('click', (event) => {
        const now = Date.now();

        if (origin && now - origin.at < SAME_GESTURE_MS) return;

        const control = event.target.closest?.('label, [role="menuitemradio"], button') ?? event.target;
        origin = { ...revealOrigin(event, control.getBoundingClientRect(), { width: win.innerWidth, height: win.innerHeight }), at: now };
    }, true);

    // A paleta pede o círculo do centro da tela, depois do clique (ou do Enter) que escolheu a ação.
    doc.addEventListener('theme-reveal-center', () => {
        origin = { ...centerOrigin({ width: win.innerWidth, height: win.innerHeight }), at: Date.now() };
    });

    flux.applyAppearance = (appearance) => {
        const root = doc.documentElement;
        const point = origin;

        origin = null;

        const wasDark = dark;
        const willBeDark = appearance === 'system' ? win.matchMedia('(prefers-color-scheme: dark)').matches : appearance === 'dark';

        dark = willBeDark;

        if (! point || ! shouldReveal({
            supported: typeof doc.startViewTransition === 'function',
            reduced: reducedMotion(),
            recent: Date.now() - point.at < RECENT_MS,
            wasDark,
            willBeDark,
        })) {
            return apply(appearance);
        }

        root.style.setProperty('--reveal-x', `${point.x}px`);
        root.style.setProperty('--reveal-y', `${point.y}px`);
        root.style.setProperty('--reveal-r', `${point.radius}px`);
        root.classList.add('theme-reveal');

        // Outra transição (a da Fila) em andamento é pulada pelo navegador: o DOM dela termina igual, só sem a animação.
        const transition = doc.startViewTransition(() => apply(appearance));
        const done = () => root.classList.remove('theme-reveal');

        transition.ready.catch(() => {}); // pulada por outra transição (a da Fila): o aviso do navegador não interessa
        transition.finished.then(done, done);
    };
}

if (typeof window !== 'undefined') installThemeReveal(window, document);
