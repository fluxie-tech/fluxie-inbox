// Diálogo de confirmação do app (resources/views/components/confirm-dialog.blade.php), no lugar do `confirm()` do navegador.
// Qualquer elemento com `data-confirm="Título? Texto."` (+ `data-confirm-label`, `data-confirm-tone="danger|primary"`) pede confirmação:
// o clique é interrompido na captura (antes do Livewire/Alpine), o diálogo abre e, ao confirmar, o mesmo elemento é clicado de novo.

/** Título = até o primeiro `?` (inclusive); texto = o resto. Sem `?`, tudo é título. */
export function splitConfirm(message) {
    const text = String(message).trim();
    const cut = text.indexOf('?');

    if (cut === -1) {
        return { title: text, text: '' };
    }

    return { title: text.slice(0, cut + 1).trim(), text: text.slice(cut + 1).trim() };
}

/** O que identifica a ação do elemento: os `wire:click` (com ou sem modificador) e a mensagem. Se, entre abrir o diálogo e confirmar, o morph do Livewire reaproveitar o nó para outro item, a chave muda. */
export function actionKey(element) {
    const clicks = [...element.attributes].filter((attr) => attr.name.startsWith('wire:click')).map((attr) => `${attr.name}=${attr.value}`).sort();

    return `${clicks.join('\u001e')}\u001f${element.getAttribute('data-confirm') ?? ''}`;
}

export function sameAction(key, element) {
    return actionKey(element) === key;
}

/** Cancelar (botão ou Esc): avisa o abridor para quem o contém decidir o foco. Não testa visibilidade: no `close` o menu da bolha ainda está na transição de saída e o abridor ainda aparece, mas some logo depois e o foco cairia no `body`. */
export function notifyCancelled(element, returnValue) {
    if (element && returnValue !== 'ok' && element.isConnected) {
        element.dispatchEvent(new CustomEvent('confirm-cancelled', { bubbles: true }));
    }
}

let pending = null;
let pendingKey = '';

/** Abre o diálogo único para quem não tem um elemento a reclicar (o servidor fez a pergunta): resolve `true` só em "confirmar". */
export function askConfirm(message, label = 'Confirmar') {
    const dialog = document.getElementById('confirm-dialog');

    // Sem o diálogo no layout não há como confirmar: nada é enviado.
    if (!dialog) {
        return Promise.resolve(false);
    }

    return new Promise((resolve) => {
        fillDialog(dialog, message, 'primary', label);
        pending = null;
        dialog.addEventListener('close', () => resolve(dialog.returnValue === 'ok'), { once: true });
        dialog.returnValue = '';
        window.dispatchEvent(new Event('modal-open'));
        dialog.showModal();
        dialog.querySelector('[value=cancel]')?.focus();
    });
}

function fillDialog(dialog, message, tone, label) {
    const { title, text } = splitConfirm(message);

    dialog.querySelector('[data-confirm-title]').textContent = title;
    dialog.querySelector('[data-confirm-text]').textContent = text;
    dialog.querySelector('[data-confirm-text]').hidden = text === '';

    dialog.querySelectorAll('[data-confirm-ok]').forEach((button) => {
        button.hidden = button.dataset.confirmOk !== tone;
        button.textContent = label;
    });
}

if (typeof document !== 'undefined') {
    // O servidor pergunta (reenvio de falha incerta): o "sim" volta por evento, sem elemento para reclicar.
    document.addEventListener('livewire:init', () => {
        Livewire.on('resend-confirmation', ({ messageId, question }) => {
            askConfirm(question, 'Tentar de novo').then((ok) => ok && Livewire.dispatch('resend-confirmed', { messageId }));
        });
    });

    document.addEventListener(
        'click',
        (event) => {
            const element = event.target instanceof Element ? event.target.closest('[data-confirm]') : null;
            const dialog = document.getElementById('confirm-dialog');

            if (!element) {
                return;
            }

            // Sem o diálogo no layout, nunca deixa a ação passar sem confirmar: cai no confirm() do navegador.
            if (!dialog) {
                if (element.dataset.confirmed !== '1' && !window.confirm(element.dataset.confirm)) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                }

                return;
            }

            if (element.dataset.confirmed === '1') {
                delete element.dataset.confirmed;

                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();

            fillDialog(dialog, element.dataset.confirm, element.dataset.confirmTone === 'danger' ? 'danger' : 'primary', element.dataset.confirmLabel || 'Confirmar');

            pending = element;
            pendingKey = actionKey(element);
            dialog.returnValue = '';
            window.dispatchEvent(new Event('modal-open'));
            dialog.showModal();
            dialog.querySelector('[value=cancel]')?.focus();
        },
        true,
    );

    document.addEventListener('close', (event) => {
        if (event.target?.id !== 'confirm-dialog') {
            return;
        }

        const element = pending;
        pending = null;

        notifyCancelled(element, event.target.returnValue);

        if (element && event.target.returnValue === 'ok' && element.isConnected && sameAction(pendingKey, element)) {
            element.dataset.confirmed = '1';
            element.click();
            // Se o clique não gerou evento (botão desabilitado), a marca não pode sobrar e liberar o próximo clique sem confirmação.
            delete element.dataset.confirmed;
        }
    }, true);
}
