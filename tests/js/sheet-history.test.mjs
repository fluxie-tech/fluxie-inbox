import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Voltar do sistema com uma folha de diálogo aberta (Transferir, Encerrar, Nova conversa, Mais), abaixo de lg: o voltar fecha a folha antes de sair da tela (decisão 6).
// A regra é pura (planDialog); o resto liga essa regra ao histórico do navegador (aqui, um histórico de mentira).
const originalWindow = globalThis.window;
const { planDialog, openDialog, closedDialog, handleDialogPop, leaveDialog } = await import('../../resources/js/sheet-history.js');

after(() => {
    if (originalWindow === undefined) delete globalThis.window;
    else globalThis.window = originalWindow;
});

const fakeWindow = ({ narrow = true, state = null } = {}) => {
    const calls = [];
    const win = {
        calls,
        matchMedia: () => ({ matches: narrow }),
        location: { href: 'http://localhost:8000/inbox?ticket=5' },
        history: {
            state,
            pushState: (s) => { calls.push(['push', s]); win.history.state = s; },
            replaceState: (s) => { calls.push(['replace', s]); win.history.state = s; },
            back: () => calls.push(['back']),
        },
    };
    globalThis.window = win;
    return win;
};

const planCases = {
    'abrir a folha empilha uma entrada': ['open', {}, false, 'push'],
    'abrir de novo com a entrada já posta não empilha outra': ['open', { sheetDialog: true }, false, 'none'],
    'fechar por Esc, X ou Cancelar desfaz a entrada': ['close', { sheetDialog: true }, false, 'back'],
    'fechar pelo próprio voltar (a entrada já saiu) não desfaz de novo': ['close', {}, false, 'none'],
    'voltar com a folha aberta fecha a folha': ['pop', {}, true, 'close'],
    'voltar sem folha aberta: nada': ['pop', {}, false, 'none'],
    'chegar a uma entrada de folha sem a folha aberta (voltar de outra tela): só mostra a tela': ['pop', { sheetDialog: true }, false, 'none'],
    'chegar a uma entrada de folha com a folha aberta: nada': ['pop', { sheetDialog: true }, true, 'none'],
};
for (const [nome, [type, state, open, esperado]] of Object.entries(planCases)) {
    test(`planDialog: ${nome}`, () => {
        assert.equal(planDialog({ narrow: true, type, state, open }), esperado);
    });
}

test('planDialog: em tela larga o histórico nunca é tocado', () => {
    assert.equal(planDialog({ narrow: false, type: 'open', state: {}, open: false }), 'none');
});

test('abrir a folha empilha uma entrada que guarda a marca da tela por baixo (a conversa continua no mesmo nível)', () => {
    const win = fakeWindow({ state: { inbox: { level: 1, ticketId: 5 }, alpine: { url: 'x' } } });

    openDialog();

    assert.deepEqual(win.calls, [['push', { inbox: { level: 1, ticketId: 5 }, alpine: { url: 'x' }, sheetDialog: true }]]);
});

test('fechar a folha pelo X desfaz a entrada dela', () => {
    const win = fakeWindow({ state: { sheetDialog: true } });

    closedDialog();

    assert.deepEqual(win.calls, [['back']]);
});

test('o voltar com a folha aberta fecha a folha e não desfaz a entrada de novo', () => {
    const win = fakeWindow({ state: { inbox: { level: 1, ticketId: 5 } } });
    const closed = [];

    handleDialogPop({ state: win.history.state }, { open: () => ({}), close: () => { closed.push('closed'); return true; } });

    assert.deepEqual(closed, ['closed']);
    assert.deepEqual(win.calls, []);
});

test('o voltar com texto digitado na folha: ela continua aberta e a entrada é reposta', () => {
    const win = fakeWindow({ state: { inbox: { level: 1, ticketId: 5 } } });

    handleDialogPop({ state: win.history.state }, { open: () => ({}), close: () => false });

    assert.deepEqual(win.calls, [['push', { inbox: { level: 1, ticketId: 5 }, sheetDialog: true }]]);
});

test('sair da tela por um link da folha tira a marca da entrada antes de fechar a folha, sem desfazer a entrada', () => {
    const win = fakeWindow({ state: { inbox: { level: 0, ticketId: null }, sheetDialog: true } });
    const dialog = { close: () => win.calls.push(['close']) };

    leaveDialog(dialog);

    assert.deepEqual(win.calls, [['replace', { inbox: { level: 0, ticketId: null } }], ['close']]);
});
