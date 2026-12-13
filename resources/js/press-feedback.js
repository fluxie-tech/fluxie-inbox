// O Enter não acende :active no botão (o Espaço acende): marca o botão por --duration-fast para o CSS encolhê-lo igual.
const timers = new WeakMap();

// transition-duration vem do navegador em segundos ("0.2s"), mas aceita "200ms" também; o token cru não serve (o build minifica para ".2s").
export function pressMs(transitionDuration) {
    const value = String(transitionDuration).split(',')[0].trim();
    const ms = parseFloat(value) * (value.endsWith('ms') ? 1 : 1000);

    return ms > 0 ? ms : 200;
}

export function pressOnEnter(event) {
    if (event.key !== 'Enter' || event.repeat) return;

    const button = event.target.closest?.('[data-flux-button]');

    if (! button || button.disabled || button.getAttribute('aria-disabled') === 'true') return;

    clearTimeout(timers.get(button));
    button.setAttribute('data-pressed', '');
    timers.set(button, setTimeout(() => button.removeAttribute('data-pressed'), pressMs(getComputedStyle(button).transitionDuration)));
}

if (typeof document !== 'undefined') document.addEventListener('keydown', pressOnEnter);
