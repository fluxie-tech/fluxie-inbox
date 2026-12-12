// Atalhos de teclado da Fila (preferência da conta; o Inbox só põe `data-queue-keys` na raiz quando ligada): J/K trocam de conversa,
// E encerra, A assume, R vai para a resposta, ? lista os atalhos. Ação em ticket vai por evento `ticket-shortcut`: o servidor confere a política.
import { visibleCards } from './queue-focus.js';

const ACTIONS = { j: 'next', k: 'prev', e: 'close', a: 'claim', r: 'reply', '?': 'help' };
const NON_TEXT_INPUTS = ['checkbox', 'radio', 'button', 'submit', 'reset', 'image', 'file', 'range', 'color'];

/** Campo onde a pessoa digita: a tecla é dela, não um atalho. */
export function isTypingTarget(el) {
    if (!el) {
        return false;
    }

    const tag = String(el.tagName ?? '').toUpperCase();
    const role = el.getAttribute?.('role');

    if (tag === 'INPUT') {
        return !NON_TEXT_INPUTS.includes(String(el.type ?? 'text').toLowerCase());
    }

    return tag === 'TEXTAREA' || tag === 'SELECT' || el.isContentEditable === true || role === 'combobox' || role === 'textbox';
}

/** A ação da tecla (`next`, `prev`, `close`, `claim`, `reply`, `help`) ou null. Ctrl+Alt com AltGraph é o AltGr do teclado brasileiro, onde o "?" pode vir assim. */
export function shortcutFor(event) {
    const altGr = event.ctrlKey && event.altKey && event.getModifierState?.('AltGraph') === true;

    if (event.metaKey || ((event.ctrlKey || event.altKey) && !altGr)) {
        return null;
    }

    if (event.repeat || event.isComposing || event.defaultPrevented || isTypingTarget(event.target)) {
        return null;
    }

    return ACTIONS[String(event.key).toLowerCase()] ?? null;
}

/** O modo teclado (`data-key-nav`) dura enquanto a pessoa navega com J/K; Tab, Enter, R e as demais teclas devolvem o foco ao comportamento normal (abrir a conversa leva o foco ao campo). */
export function keepsKeyNav(event) {
    return ['j', 'k', 'shift', 'control', 'alt', 'meta', 'altgraph'].includes(String(event.key).toLowerCase());
}

/** Desligados na conta (sem `data-queue-keys` na Fila) ou com um diálogo aberto, a tecla é da página (WCAG 2.1.4). */
export function shouldListen(doc) {
    return doc.querySelector('[data-queue-keys]') !== null && doc.querySelector('dialog[open]') === null;
}

/** Índice do card seguinte ou anterior, sem dar a volta; `current = -1` é "nenhum" (o anterior não leva a lugar nenhum) e lista vazia é -1. */
export function stepCard(count, current, action) {
    if (count === 0) {
        return -1;
    }

    if (current < 0) {
        return action === 'next' ? 0 : -1;
    }

    return action === 'next' ? Math.min(current + 1, count - 1) : Math.max(current - 1, 0);
}

if (typeof document !== 'undefined') {
    const move = (action) => {
        const cards = visibleCards(document.querySelectorAll('.queue-card'));
        const current = cards.findIndex((card) => card.getAttribute('aria-current') === 'true');
        const card = cards[stepCard(cards.length, current, action)];

        if (card && card !== cards[current]) {
            // Sem isto o campo de resposta tomaria o foco da conversa recém-aberta (composer-mode.js) e o próximo J/K viraria texto.
            document.body.setAttribute('data-key-nav', '');
            card.click();
            card.focus();
            card.scrollIntoView({ block: 'nearest' });
        }
    };

    const claim = () => {
        const button = Array.from(document.querySelectorAll('[data-shortcut="a"]')).find((el) => el.offsetParent !== null);

        if (button) {
            button.click();
        } else {
            window.dispatchEvent(new CustomEvent('ticket-shortcut', { detail: { action: 'claim' } }));
        }
    };

    const run = {
        next: () => move('next'),
        prev: () => move('prev'),
        reply: () => window.dispatchEvent(new Event('composer-focus')),
        close: () => window.dispatchEvent(new CustomEvent('ticket-shortcut', { detail: { action: 'close' } })),
        claim,
        help: () => document.getElementById('queue-keys-help')?.showModal(),
    };

    // O mouse volta ao comportamento de sempre: abrir a conversa leva o foco ao campo.
    document.addEventListener('pointerdown', () => document.body.removeAttribute('data-key-nav'));

    document.addEventListener('keydown', (event) => {
        if (!keepsKeyNav(event)) {
            document.body.removeAttribute('data-key-nav');
        }

        if (!shouldListen(document)) {
            return;
        }

        const action = shortcutFor(event);

        if (action) {
            event.preventDefault();
            run[action]();
        }
    });
}
