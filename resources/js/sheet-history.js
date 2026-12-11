// Voltar do sistema com uma folha de diálogo aberta (Transferir, Encerrar, Nova conversa, Mais), só abaixo de `lg` (decisão 6): o voltar fecha a folha antes de sair da tela.
// A folha ganha uma entrada no histórico (`history.state.sheetDialog`), que copia o estado da tela por baixo (a marca `inbox` e a `alpine` do Livewire ficam iguais).
// Os botões da própria folha (X, Cancelar, Esc, véu, arrasto) desfazem a entrada em vez de empilhar outra.
import { requestClose } from './sheet-drag.js';

const NARROW = '(max-width: 1023.98px)';
// `sheet-full`: o flyout de tela cheia da ficha do contato (abaixo de lg); não é arrastável, só entra na história do voltar.
const SELECTOR = 'dialog.sheet, dialog.sheet-full';

/** O que fazer com o histórico. `type`: 'open' (a folha abriu), 'close' (a folha fechou) ou 'pop' (o navegador chegou à entrada `state`). */
export function planDialog({ narrow, type, state, open }) {
    if (! narrow) return 'none';
    if (type === 'open') return state?.sheetDialog ? 'none' : 'push';
    if (type === 'close') return state?.sheetDialog ? 'back' : 'none';
    // Chegar a uma entrada de folha (vinda de outra tela ou do avançar) só mostra a tela; a folha não reabre.
    return open && ! state?.sheetDialog ? 'close' : 'none';
}

const isNarrow = () => window.matchMedia(NARROW).matches;
const openSheet = () => [...document.querySelectorAll(SELECTOR)].find((dialog) => dialog.open) ?? null;

export function openDialog() {
    if (planDialog({ narrow: isNarrow(), type: 'open', state: window.history.state, open: true }) !== 'push') return;

    window.history.pushState({ ...window.history.state, sheetDialog: true }, '', window.location.href);
}

export function closedDialog() {
    if (planDialog({ narrow: isNarrow(), type: 'close', state: window.history.state, open: false }) === 'back') window.history.back();
}

// A tela vai trocar (`wire:navigate` por um link da folha): a entrada da folha deixa de ser dela e a folha fecha antes de o Livewire guardar a página, senão a volta a mostraria aberta.
export function leaveDialog(dialog) {
    if (dialog === null) return;

    const { sheetDialog, ...rest } = window.history.state ?? {};
    if (sheetDialog) window.history.replaceState(rest, '', window.location.href);
    dialog.close();
}

export function handleDialogPop(event, dialogs = { open: openSheet, close: requestClose }) {
    const dialog = dialogs.open();
    const plan = planDialog({ narrow: isNarrow(), type: 'pop', state: event.state, open: dialog !== null });

    // Com texto digitado a folha não fecha (inbox-modal.js): a entrada é reposta, senão a próxima volta já sairia da tela.
    if (plan === 'close' && ! dialogs.close(dialog)) window.history.pushState({ ...window.history.state, sheetDialog: true }, '', window.location.href);
}

// Sem `document` (testes em node) os ouvintes não rodam.
if (typeof document !== 'undefined') {
    // Recarregar com a folha aberta deixa a marca na entrada, mas a folha não volta: tira a marca.
    if (window.history.state?.sheetDialog) {
        const { sheetDialog, ...rest } = window.history.state;
        window.history.replaceState(rest, '', window.location.href);
    }

    new MutationObserver((mutations) => {
        if (mutations.some((m) => m.target.matches?.(SELECTOR) && m.target.open)) openDialog();
    }).observe(document, { attributes: true, attributeFilter: ['open'], subtree: true });

    // `close` não borbulha, mas a captura pega.
    document.addEventListener('close', (event) => { if (event.target.matches?.(SELECTOR)) closedDialog(); }, true);
    window.addEventListener('popstate', (event) => handleDialogPop(event));
    document.addEventListener('livewire:navigate', () => leaveDialog(openSheet()));
}
