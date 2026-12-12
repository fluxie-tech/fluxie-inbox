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

// Faz de conta de `querySelectorAll`: respeita a tag e os `:not([type=x])` do seletor, para o teste enxergar o que o seletor exclui.
const select = (fields, selector) => fields.filter((field) => selector.split(',').some((part) => {
    const [tag] = part.trim().match(/^\w+/) ?? [];

    return field.tag === tag && [...part.matchAll(/:not\(\[type=(\w+)\]\)/g)].every(([, type]) => field.type !== type);
}));

const open = ({ values = [], fields = values.map((value) => ({ tag: 'textarea', value })), panel = 'transfer', owner = true, changesOnly = false } = {}) => {
    const listeners = {};
    const dialog = {
        attributes: {},
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
        addEventListener: (type, handler) => { listeners[type] = handler; },
        removeEventListener: (type, handler) => { if (listeners[type] === handler) delete listeners[type]; },
    };
    const closed = [];
    const modal = factories.inboxModal();

    modal.$el = { hasAttribute: (name) => (owner && name === 'data-releases-panel') || (changesOnly && name === 'data-changes-only'), addEventListener: (type, handler) => { listeners[type] = handler; }, removeEventListener: (type, handler) => { if (listeners[type] === handler) delete listeners[type]; }, closest: () => dialog, querySelector: () => ({ id: 'transfer-title' }), querySelectorAll: (selector) => select(fields, selector) };
    // O `$wire` do Livewire devolve uma função para qualquer nome ausente: sem `panel`/`closePanel` no componente, `$wire.panel` é verdadeiro e chamar quebra (500).
    modal.$nextTick = (callback) => callback();
    modal.$wire = owner ? { panel, closePanel: () => closed.push(true) } : new Proxy({}, { get: () => () => { throw new Error('método inexistente no componente'); } });
    modal.init();

    return { modal, listeners, closed, dialog };
};

for (const [nome, values, bloqueia] of [
    ['sem texto digitado o Esc fecha', ['', '   '], false],
    ['com texto digitado o Esc não fecha', ['cliente pediu retorno'], true],
]) {
    test(nome, () => {
        const { modal, listeners } = open({ values });
        let prevented = false;

        listeners.cancel({ preventDefault: () => { prevented = true; } });

        assert.equal(prevented, bloqueia);
        assert.equal(modal.warning, bloqueia ? 'Há texto digitado. Use Cancelar para descartar.' : '');
    });
}

test('apagar o texto depois do aviso apaga o aviso; com texto sobrando ele fica', () => {
    const fields = [{ tag: 'textarea', value: 'cliente pediu retorno' }];
    const { modal, listeners } = open({ fields });

    listeners.cancel({ preventDefault: () => {} });
    listeners.input();
    assert.equal(modal.warning, 'Há texto digitado. Use Cancelar para descartar.');

    fields[0].value = '  ';
    listeners.input();
    assert.equal(modal.warning, '');
});

test('fechar o diálogo (Cancelar) apaga o aviso, para ele não reaparecer na próxima abertura', () => {
    const { modal, listeners } = open({ owner: false, values: ['cliente pediu retorno'] });

    listeners.cancel({ preventDefault: () => {} });
    assert.equal(modal.warning, 'Há texto digitado. Use Cancelar para descartar.');

    listeners.close();

    assert.equal(modal.warning, '');
});

test('na ficha do contato (data-changes-only) o Esc só é barrado por valor alterado, não pelo que já veio preenchido', () => {
    const fields = [{ tag: 'input', type: 'text', value: 'Maria' }];
    const { listeners } = open({ fields, changesOnly: true });
    let prevented = false;
    const cancel = () => listeners.cancel({ preventDefault: () => { prevented = true; } });

    cancel();
    assert.equal(prevented, false);

    fields[0].value = 'Mariana';
    cancel();
    assert.equal(prevented, true);
});

test('o rádio marcado (motivo, setor) não conta como texto e o Esc fecha', () => {
    const { listeners } = open({ fields: [{ tag: 'input', type: 'radio', value: '3' }, { tag: 'textarea', value: '' }] });
    let prevented = false;

    listeners.cancel({ preventDefault: () => { prevented = true; } });

    assert.equal(prevented, false);
});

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

test('modal de componente sem painel (Nova conversa) fecha sem chamar closePanel', () => {
    const { listeners } = open({ owner: false });

    assert.doesNotThrow(() => listeners.close());
});

test('o diálogo ganha o nome do título do modal e o perde ao sair', () => {
    const { modal, dialog } = open();

    assert.equal(dialog.attributes['aria-labelledby'], 'transfer-title');

    modal.destroy();

    assert.equal(dialog.attributes['aria-labelledby'], undefined);
});

test('ao sair da tela o componente solta os ouvintes do diálogo', () => {
    const { modal, listeners } = open();

    modal.destroy();

    assert.deepEqual(Object.keys(listeners), []);
});
