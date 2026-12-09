import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Painel Transferir/Encerrar: abre com o foco no primeiro campo, devolve o foco ao botão que o abriu e o Esc só fecha painel sem texto.
const factories = {};
const originals = { document: globalThis.document, window: globalThis.window };
let initHandler;

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; }, activeElement: null };
globalThis.window = { Alpine: { data: (name, factory) => { factories[name] = factory; } } };

await import('../../resources/js/inbox-panel.js');
initHandler();

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const settle = () => new Promise((resolve) => setImmediate(resolve));

const open = ({ opener = { tagName: 'BUTTON' }, field = null, fields = [] } = {}) => {
    const closed = [];
    const panel = factories.inboxPanel();

    globalThis.document.activeElement = opener;
    panel.$el = { querySelector: () => field, querySelectorAll: () => fields };
    panel.$nextTick = (fn) => fn();
    panel.$wire = { closePanel: () => { closed.push(true); return Promise.resolve(); } };
    panel.init();

    return { panel, closed };
};

test('abrir o painel leva o foco ao primeiro campo e sem campo não lança', () => {
    let focus = 0;

    open({ field: { focus: () => focus++ } });
    assert.equal(focus, 1);

    assert.doesNotThrow(() => open({ field: null }));
});

for (const [nome, isConnected, focused] of [['ainda na tela', true, 1], ['saiu da tela', false, 0]]) {
    test(`fechar o painel devolve o foco ao botão que o abriu só se ele está ${nome}`, async () => {
        const focusCalls = [];
        const { panel } = open({ opener: { isConnected, focus: (options) => focusCalls.push(options) } });

        panel.close();
        await settle();

        assert.equal(focusCalls.length, focused);
        if (focused) assert.deepEqual(focusCalls[0], { preventScroll: true });
    });
}

for (const [nome, fields, defaultPrevented, fecha] of [
    ['painel sem texto fecha com Esc', [{ value: '' }, { value: '   ' }], false, true],
    ['texto digitado segura o Esc', [{ value: 'cliente pediu retorno' }], false, false],
    ['Esc que outro componente já consumiu (lista de respostas rápidas) não fecha o painel', [{ value: '' }], true, false],
]) {
    test(nome, () => {
        const { panel, closed } = open({ fields });

        panel.escape({ defaultPrevented });

        assert.equal(closed.length, fecha ? 1 : 0);
    });
}
