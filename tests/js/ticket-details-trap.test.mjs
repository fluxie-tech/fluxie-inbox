import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Folha de detalhes: o trap de foco só vale com a folha aberta e sem diálogo modal (busca Ctrl+K, confirmação) por cima dela.
const factories = {};
const initHandlers = [];
let openDialogs = 0;
let triggers = [];

const originals = { document: globalThis.document, window: globalThis.window };

globalThis.document = { addEventListener: (event, handler) => { if (event === 'alpine:init') initHandlers.push(handler); }, querySelector: () => (openDialogs > 0 ? {} : null), querySelectorAll: () => triggers };
globalThis.window = { localStorage: { getItem: () => null }, Alpine: { data: (name, factory) => { factories[name] = factory; } } };

await import('../../resources/js/ticket-details.js');
initHandlers.forEach((handler) => handler());

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

for (const [sheet, modal, trapped] of [[true, false, true], [true, true, false], [false, false, false]]) {
    test(`trap com folha ${sheet ? 'aberta' : 'fechada'} e diálogo ${modal ? 'aberto' : 'fechado'}: ${trapped}`, () => {
        const details = factories.ticketDetails();

        details.sheet = sheet;
        details.modal = modal;

        assert.equal(details.trapped, trapped);
    });
}

for (const [dialogs, modal] of [[0, false], [1, true]]) {
    test(`ao fechar um diálogo com ${dialogs} ainda aberto(s), modal fica ${modal}`, () => {
        const details = factories.ticketDetails();

        details.modal = true;
        openDialogs = dialogs;
        details.modalClosed();

        assert.equal(details.modal, modal);
    });
}

// Transferir/Encerrar da folha: o botão tocado fica escondido com a folha; quando a folha da ação fecha, o foco vai ao gatilho visível da conversa.
for (const [pending, dialogs, focused] of [[true, 0, true], [true, 1, false], [false, 0, false]]) {
    test(`ao fechar a folha da ação (pendente ${pending}, ${dialogs} diálogo(s) aberto(s)): foco ${focused ? 'vai' : 'não vai'} ao gatilho`, () => {
        const details = factories.ticketDetails();
        let focusedTrigger = false;
        triggers = [{ offsetParent: null, focus: () => { throw new Error('escondido'); } }, { offsetParent: {}, focus: () => { focusedTrigger = true; } }];

        details.actionPending = pending;
        openDialogs = dialogs;
        details.modalClosed();

        assert.equal(focusedTrigger, focused);
    });
}

test('tocar na ação fecha a folha', () => {
    const details = factories.ticketDetails();
    details.sheet = true;

    details.actionOpened();

    assert.equal(details.sheet, false);
    assert.equal(details.actionPending, true);
});

test('abrir o atendimento anterior baixa o foco preso e pede a folha pelo nome', () => {
    const details = factories.ticketDetails();
    const pedidos = [];
    details.$dispatch = (evento, detalhe) => pedidos.push([evento, detalhe]);
    details.sheet = true;

    details.openPrevious();

    assert.equal(details.trapped, false);
    assert.deepEqual(pedidos, [['modal-show', { name: 'previous-ticket' }]]);
});
