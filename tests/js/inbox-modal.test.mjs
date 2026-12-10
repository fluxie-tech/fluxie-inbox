import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Modal Transferir: Esc e clique fora não descartam texto digitado; qualquer fechamento do diálogo avisa o servidor (closePanel) se o painel ainda está aberto.
const factories = {};
const initHandlers = [];
const originals = { document: globalThis.document, window: globalThis.window };

globalThis.document = { addEventListener: (event, handler) => { initHandlers.push(handler); } };
globalThis.window = { Alpine: { data: (name, factory) => { factories[name] = factory; } } };

await import('../../resources/js/inbox-modal.js');
initHandlers.forEach((handler) => handler());

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const open = ({ values = [], panel = 'transfer' } = {}) => {
    const listeners = {};
    const dialog = {
        addEventListener: (type, handler) => { listeners[type] = handler; },
        removeEventListener: (type, handler) => { if (listeners[type] === handler) delete listeners[type]; },
    };
    const closed = [];
    const modal = factories.inboxModal();

    modal.$el = { closest: () => dialog, querySelectorAll: () => values.map((value) => ({ value })) };
    modal.$wire = { panel, closePanel: () => closed.push(true) };
    modal.init();

    return { modal, listeners, closed };
};

for (const [nome, values, bloqueia] of [
    ['sem texto digitado o Esc fecha', ['', '   '], false],
    ['com texto digitado o Esc não fecha', ['cliente pediu retorno'], true],
]) {
    test(nome, () => {
        const { listeners } = open({ values });
        let prevented = false;

        listeners.cancel({ preventDefault: () => { prevented = true; } });

        assert.equal(prevented, bloqueia);
    });
}

for (const [nome, panel, avisa] of [
    ['fechar o diálogo pelo X, Esc ou fora libera o painel no servidor', 'transfer', true],
    ['diálogo que o servidor já fechou não pede closePanel de novo', null, false],
]) {
    test(nome, () => {
        const { listeners, closed } = open({ panel });

        listeners.close();

        assert.equal(closed.length, avisa ? 1 : 0);
    });
}

test('ao sair da tela o componente solta os ouvintes do diálogo', () => {
    const { modal, listeners } = open();

    modal.destroy();

    assert.deepEqual(Object.keys(listeners), []);
});
