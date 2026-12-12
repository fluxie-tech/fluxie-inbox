import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Estado do menu único da conversa: o alvo é relido da bolha antes de cada ação (o tempo real pode ter mudado o que ela permite).
const factories = {};
let initHandler;

const originalDocument = globalThis.document;
const originalWindow = globalThis.window;

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; } };
globalThis.requestAnimationFrame = (fn) => fn();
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

    component.$root = { querySelector: () => (dataset === null ? null : { dataset, focus() {}, querySelector: () => null }) };
    component.$wire = { $parent: new Proxy({}, { get: (_, name) => (...args) => calls.push([name, ...args]) }) };
    component.init();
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

        return dataset ? { dataset, focus() {}, querySelector: () => null } : null;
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

test('salvar com a bolha que deixou de ser editável não chama o servidor e mantém a edição aberta', () => {
    const { component, calls } = twoBubbles({ 1: { messageMenu: '1' } });

    component.editingId = 1;
    component.saveEdit();

    assert.deepEqual(calls, []);
    assert.equal(component.editingId, 1);
});

/** Duas bolhas com chevron falso; `writes` guarda cada valor gravado em `actionsOpen` (o `false` no meio do caminho esconde o menu no build CSP). */
const swapRig = () => {
    const chevron = () => { const el = { aria: 'false', dataset: { menuButton: '' }, setAttribute(name, value) { if (name === 'aria-expanded') el.aria = value; } }; return el; };
    const bubble = (id) => { const button = chevron(); return { button, dataset: { messageMenu: String(id), react: '' }, querySelector: () => button }; };
    const bubbles = { 1: bubble(1), 2: bubble(2) };
    const { component } = menu({});
    const writes = [];
    let actionsOpen = false;

    Object.defineProperty(component, 'actionsOpen', { get: () => actionsOpen, set: (value) => { writes.push(value); actionsOpen = value; } });
    component.$root = { querySelector: (selector) => bubbles[selector.match(/"(\d+)"/)[1]], closest: () => null };
    component.$refs = { actions: { getClientRects: () => [1], offsetWidth: 100, offsetHeight: 100, querySelectorAll: () => [] } };
    globalThis.window.getSelection = () => ({ rangeCount: 0, isCollapsed: true, toString: () => '' });
    globalThis.window.innerWidth = 1000;
    globalThis.window.innerHeight = 800;
    globalThis.document.activeElement = null;
    bubbles[1].button.getBoundingClientRect = bubbles[2].button.getBoundingClientRect = () => ({ top: 10, bottom: 30, left: 0, right: 500 });
    writes.length = 0;

    return { component, bubbles, writes };
};

test('trocar de bolha com o menu aberto nunca grava actionsOpen=false no caminho', async () => {
    const { component, bubbles, writes } = swapRig();

    await component.openActions(bubbles[1], null);
    writes.length = 0;
    await component.openActions(bubbles[2], null);

    assert.equal(writes.includes(false), false);
    assert.equal(component.actionsOpen, true);
    assert.equal(component.target.id, 2);
    assert.equal(bubbles[1].button.aria, 'false');
    assert.equal(bubbles[2].button.aria, 'true');
});

test('fechar logo depois de abrir não deixa o menu aberto invisível', async () => {
    const { component, bubbles } = swapRig();

    const opening = component.openActions(bubbles[1], null);

    component.closeActions();
    await opening;

    assert.equal(component.actionsOpen, false);
});

test('botão direito noutra bolha com o menu aberto também troca sem passar por false', async () => {
    const { component, bubbles, writes } = swapRig();

    await component.openActions(bubbles[1], null);
    writes.length = 0;
    component.onContextMenu({ button: 2, target: { closest: (sel) => (sel === '[data-message-menu]' ? bubbles[2] : null) }, clientX: 5, clientY: 5, shiftKey: false, ctrlKey: false, preventDefault() {} });
    await new Promise((resolve) => setTimeout(resolve, 0));

    assert.equal(writes.includes(false), false);
    assert.equal(component.target.id, 2);
});

/** Linha da bolha 7 com o botão mínimo; `track` lê só `closest`, `dataset` e `activeElement`. */
const trackRig = (focused, t) => {
    const { component } = menu({});
    const button = {};
    const bubble = { dataset: { messageMenu: '7' }, querySelector: () => button };
    const row = { closest: (sel) => (sel === '.msg-row' ? { querySelector: () => bubble } : null) };

    const saved = globalThis.document;

    t.after(() => { globalThis.document = saved; });
    globalThis.document = { ...saved, activeElement: focused ? button : null };
    component.actionsOpen = false;
    Object.assign(component, { hoverId: 7, menuFits: true, floatMenu: false });

    return { component, row };
};

test('mesma bolha: depois do blur do botão mínimo o mouse traz o flutuante de volta', (t) => {
    const { component, row } = trackRig(false, t);

    component.track({ type: 'mouseover', target: row });

    assert.equal(component.floatMenu, true);
});

test('mesma bolha com o botão mínimo focado: o flutuante fica escondido', (t) => {
    const { component, row } = trackRig(true, t);

    component.track({ type: 'mouseover', target: row });

    assert.equal(component.floatMenu, false);
});

test('cancelar a edição devolve o foco à bolha editada', () => {
    const { component } = menu({});
    const focused = [];

    component.focusBubble = (id) => focused.push(id);
    component.editingId = 7;
    component.target.id = 9;
    component.editNotice = 'x';
    component.cancelEdit();

    assert.deepEqual(focused, [7]);
    assert.equal(component.editingId, null);
    assert.equal(component.editNotice, '');
});

test('mesma bolha: focusin fora do botão mínimo não religa o flutuante', (t) => {
    const { component, row } = trackRig(false, t);

    component.track({ type: 'focusin', target: row });

    assert.equal(component.floatMenu, false);
});

test('closeAll com os flutuantes escondidos ainda limpa o hoverId', () => {
    const { component } = menu({ messageMenu: '7' });

    component.actionsOpen = false;
    component.hoverId = 7;
    component.closeAll();

    assert.equal(component.hoverId, null);
});

test('o "editada ·" abre e fecha o "Antes:" só da mensagem dele', () => {
    const { component } = menu({ messageMenu: '7' });

    component.toggleBefore(7);
    component.toggleBefore(8);
    assert.deepEqual([component.isBefore(7), component.isBefore(8), component.isBefore(9)], [true, true, false]);

    component.toggleBefore(7);
    assert.deepEqual([component.isBefore(7), component.isBefore(8)], [false, true]);
});
