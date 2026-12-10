// O toast do Flux não declara papel: erro (variante danger) vira role="alert"; os demais, role="status".
export function toastRole(variant) {
    return variant === 'danger' ? 'alert' : 'status';
}

function apply(dialog) {
    dialog.setAttribute('role', toastRole(dialog.dataset.variant));
}

if (typeof document !== 'undefined') {
    new MutationObserver((records) => {
        for (const record of records) {
            const target = record.target;

            if (record.type === 'attributes' && target.matches?.('[data-flux-toast-dialog]')) {
                apply(target);
            }

            record.addedNodes.forEach((node) => {
                if (node.nodeType !== 1) return;
                if (node.matches('[data-flux-toast-dialog]')) apply(node);
                node.querySelectorAll('[data-flux-toast-dialog]').forEach(apply);
            });
        }
    }).observe(document, { subtree: true, childList: true, attributes: true, attributeFilter: ['data-variant'] });
}
