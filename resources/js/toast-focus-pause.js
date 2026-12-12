// Aviso com ação ("Desfazer") pausa o prazo também quando o foco do teclado está dentro dele, como o Flux já faz com o mouse.
// O Flux pausa no `mouseenter` do toast e retoma no `mouseleave`: aqui o foco dispara o mesmo evento, sem copiar o componente.

/** Qual evento do mouse o foco imita: entrar pausa; sair retoma, a não ser que o foco siga no aviso ou o mouse esteja sobre ele. */
export function focusPauseEvent(type, { toInside = false, hovering = false } = {}) {
    if (type === 'focusin') return 'mouseenter';

    return toInside || hovering ? null : 'mouseleave';
}

if (typeof document !== 'undefined') {
    const toastOf = (node) => node?.closest?.('[data-flux-toast-dialog]');
    // Só o aviso com ação: o Flux remove o modelo da ação quando não há.
    const actionToast = (node) => {
        const toast = toastOf(node);

        return toast?.querySelector('[data-flux-toast-action]') ? toast : null;
    };
    const send = (toast, type) => toast.dispatchEvent(new MouseEvent(type));

    document.addEventListener('focusin', (event) => {
        const toast = actionToast(event.target);
        if (toast) send(toast, focusPauseEvent('focusin'));
    });

    document.addEventListener('focusout', (event) => {
        const toast = actionToast(event.target);
        const type = toast && focusPauseEvent('focusout', { toInside: toast.contains(event.relatedTarget), hovering: toast.matches(':hover') });
        if (type) send(toast, type);
    });

    // O aviso que some com o foco dentro (o clique em "Desfazer" o fecha) não dispara `focusout`, e o Flux só zera a pausa quando não sobra aviso:
    // a cada mudança na pilha, se nada tem foco nem mouse, o que sobrou retoma.
    const release = () => {
        const left = document.querySelector('ui-toast-group [data-flux-toast-dialog]');

        if (left && ! document.querySelector('ui-toast-group [data-flux-toast-dialog]:is(:hover, :focus-within)')) {
            send(left, 'mouseleave');
        }
    };
    const watched = new WeakSet();

    document.addEventListener('toast-show', () => {
        // O Flux monta o aviso depois do evento.
        requestAnimationFrame(() => document.querySelectorAll('ui-toast-group').forEach((group) => {
            if (watched.has(group)) return;
            watched.add(group);
            new MutationObserver(release).observe(group, { childList: true });
        }));
    });
}
