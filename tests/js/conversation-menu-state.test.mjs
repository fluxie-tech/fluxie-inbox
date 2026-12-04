import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Estado do menu único da conversa: o alvo é relido da bolha antes de cada ação (o tempo real pode ter mudado o que ela permite).
const factories = {};
let initHandler;

const originalDocument = globalThis.document;
const originalWindow = globalThis.window;

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; } };
globalThis.window = { Alpine: { data: (name, factory) => { factories[name] = factory; } } };

await import('../../resources/js/conversation-context-menu.js');
initHandler();

after(() => {
    for (const [nome, original] of [['document', originalDocument], ['window', originalWindow]]) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

/** `dataset` é o que a bolha tem agora no DOM (null: a bolha sumiu). */
const menu = (dataset) => {
    const calls = [];
    const component = factories.conversationContextMenu();

    component.$root = { querySelector: () => (dataset === null ? null : { dataset }) };
    component.$wire = { $parent: new Proxy({}, { get: (_, name) => (...args) => calls.push([name, ...args]) }) };
    component.$nextTick = (fn) => fn?.();
    component.$dispatch = (...args) => calls.push(['dispatch', ...args]);
    component.target = { ...component.target, id: 7 };
    component.actionsOpen = true;

    return { component, calls };
};

test('ação com a bolha sumida fecha e não chama o servidor', () => {
    const { component, calls } = menu(null);

    component.revoke();

    assert.deepEqual(calls, []);
    assert.equal(component.actionsOpen, false);
});

test('ação relê a bolha: sem data-edit o editar não liga e sem data-revoke o apagar não chama o servidor', () => {
    const { component, calls } = menu({ messageMenu: '7', body: 'oi' });

    component.target.edit = true;
    component.target.revoke = true;
    component.startEdit();
    component.revoke();

    assert.equal(component.editingId, null);
    assert.deepEqual(calls, []);
});

test('ação relê a bolha: com as flags no dataset o servidor é chamado', () => {
    const { component, calls } = menu({ messageMenu: '7', body: 'oi', edit: '', revoke: '', react: '' });

    component.startEdit();
    component.revoke();
    component.react('👍');

    assert.equal(component.editingId, 7);
    assert.equal(component.editText, 'oi');
    assert.deepEqual(calls, [['revoke', 7], ['react', 7, '👍']]);
});

test('flag sem valor conta como ligada', async () => {
    const { messageTarget } = await import('../../resources/js/context-menu-helpers.js');

    assert.equal(messageTarget({ messageMenu: '7', edit: '' }).edit, true);
});

test('fechar o menu mantém o alvo para o confirmar do Apagar', () => {
    const { component, calls } = menu({ messageMenu: '7', revoke: '' });

    component.closeActions();
    component.revoke();

    assert.deepEqual(calls, [['revoke', 7]]);
});

/** Duas bolhas no DOM: `bubbles` mapeia id para dataset (ausente: a bolha sumiu). */
const twoBubbles = (bubbles) => {
    const { component, calls } = menu({});

    component.$root = { querySelector: (selector) => {
        const dataset = bubbles[selector.match(/"(\d+)"/)[1]];

        return dataset ? { dataset } : null;
    } };

    return { component, calls };
};

test('salvar confere a bolha em edição, não a última tocada nos menus', () => {
    const { component, calls } = twoBubbles({ 1: { messageMenu: '1', edit: '' }, 2: { messageMenu: '2' } });

    component.editingId = 1;
    component.editText = 'novo';
    component.target = { ...component.target, id: 2 };
    component.saveEdit();

    assert.deepEqual(calls, [['editMessage', 1, 'novo']]);
    assert.equal(component.editingId, null);
});

test('salvar com a bolha que deixou de ser editável não chama o servidor e limpa a edição', () => {
    const { component, calls } = twoBubbles({ 1: { messageMenu: '1' } });

    component.editingId = 1;
    component.saveEdit();

    assert.deepEqual(calls, []);
    assert.equal(component.editingId, null);
});
