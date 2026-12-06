import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { copyText, messageTarget, pointInRects, pointRect } from '../../resources/js/context-menu-helpers.js';

test('pointRect: retângulo de tamanho zero no ponto, com a direita à largura do menu para abrir à direita do ponto', () => {
    assert.deepEqual(pointRect(300, 200, 150), { top: 200, bottom: 200, right: 450 });
});

test('pointInRects: o ponto cai dentro de um dos retângulos da seleção', () => {
    const rects = [{ left: 10, right: 100, top: 10, bottom: 30 }, { left: 10, right: 60, top: 30, bottom: 50 }];

    assert.equal(pointInRects(rects, 50, 20), true);
    assert.equal(pointInRects(rects, 50, 40), true);
    assert.equal(pointInRects(rects, 90, 40), false, 'segunda linha é mais curta');
    assert.equal(pointInRects(rects, 500, 500), false);
    assert.equal(pointInRects([], 50, 20), false);
});

test('copyText: grava pela API da área de transferência e não usa o modo antigo', async () => {
    const calls = [];

    await copyText('abc', { clipboard: { writeText: async (t) => calls.push(['api', t]) }, legacy: () => calls.push(['legacy']) });

    assert.deepEqual(calls, [['api', 'abc']]);
});

test('copyText: sem permissão da área de transferência usa o modo antigo, sem lançar erro', async () => {
    const calls = [];
    const clipboard = { writeText: async () => { throw new DOMException('negado', 'NotAllowedError'); } };

    await copyText('abc', { clipboard, legacy: () => calls.push('legacy') });

    assert.deepEqual(calls, ['legacy']);
});

test('copyText: sem a API (contexto inseguro) usa o modo antigo', async () => {
    const calls = [];

    await copyText('abc', { clipboard: undefined, legacy: () => calls.push('legacy') });

    assert.deepEqual(calls, ['legacy']);
});

test('messageTarget: lê id, permissões, texto e horários do dataset da bolha', () => {
    const target = messageTarget({ messageMenu: '12', react: '', body: 'oi', edit: '', revoke: '', out: '', sent: '05/11 10:00', delivered: '05/11 10:01' });

    assert.deepEqual(target, { id: 12, react: true, hasText: true, note: false, body: 'oi', edit: true, revoke: true, out: true, sent: '05/11 10:00', delivered: '05/11 10:01', read: '' });
});

test('messageTarget: bolha do cliente sem texto não oferece copiar, editar nem apagar; sem dataset, id nulo', () => {
    const target = messageTarget({ messageMenu: '3', sent: 'x' });

    assert.equal(target.id, 3);
    for (const flag of ['react', 'hasText', 'note', 'edit', 'revoke', 'out']) {
        assert.equal(target[flag], false, flag);
    }
    assert.equal(target.body, '');
    assert.equal(messageTarget({}).id, null);
});

// Componente Alpine `conversationContextMenu`, com a raiz e o Livewire simulados.
const registered = {};
const originals = { document: globalThis.document, window: globalThis.window };

globalThis.document = { addEventListener: (event, handler) => { registered[event] = handler; }, activeElement: null };
globalThis.window = { Alpine: { data: (name, factory) => { registered[name] = factory; } } };

await import('../../resources/js/conversation-context-menu.js');
registered['alpine:init']();
globalThis.requestAnimationFrame = (fn) => fn();

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
    delete globalThis.requestAnimationFrame;
});

function component({ bubbles = {} } = {}) {
    const calls = [];
    const c = registered.conversationContextMenu();

    c.$root = { querySelector: (selector) => bubbles[/"(\d+)"/.exec(selector)?.[1]] ?? null };
    c.$wire = { $parent: { editMessage: (...a) => calls.push(['edit', ...a]), react: (...a) => calls.push(['react', ...a]), reply: (...a) => calls.push(['reply', ...a]), revoke: (...a) => calls.push(['revoke', ...a]) } };
    c.$nextTick = async () => {};
    c.$dispatch = () => {};

    return { c, calls };
}

function bubble(id, dataset) {
    return { dataset: { messageMenu: String(id), ...dataset }, focused: 0, focus() { this.focused += 1; } };
}

test('saveEdit fora do prazo mantém o texto e avisa', () => {
    const b = bubble(5, { body: 'oi' });
    const { c, calls } = component({ bubbles: { 5: b } });

    c.editingId = 5;
    c.editText = 'texto novo';
    c.saveEdit();

    assert.equal(c.editingId, 5);
    assert.equal(c.editText, 'texto novo');
    assert.equal(c.editNotice, 'O prazo de 15 minutos para editar acabou. Copie o texto se quiser enviá-lo de novo.');
    assert.deepEqual(calls, []);
});

test('foco volta para a bolha depois de salvar', () => {
    const b = bubble(5, { body: 'oi', edit: '' });
    const { c, calls } = component({ bubbles: { 5: b } });

    c.editingId = 5;
    c.editText = 'novo';
    c.saveEdit();

    assert.deepEqual(calls, [['edit', 5, 'novo']]);
    assert.equal(c.editingId, null);
    assert.equal(b.focused, 1);
});

test('foco volta para a bolha depois de reagir', () => {
    const b = bubble(5, { react: '' });
    const { c } = component({ bubbles: { 5: b } });

    c.target = { ...c.target, id: 5 };
    c.react('👍');

    assert.equal(b.focused, 1);
});

test('foco volta para a bolha depois de escolher item', () => {
    const b = bubble(5, { body: 'oi' });
    const { c } = component({ bubbles: { 5: b } });

    c.target = { ...c.target, id: 5 };
    c.copy();
    c.reply();

    assert.equal(b.focused, 2);
});

test('foco vai para o textarea ao começar a editar', async () => {
    const area = { focused: 0, getClientRects: () => [1], focus() { this.focused += 1; } };
    const b = { ...bubble(5, { body: 'oi', edit: '' }), querySelector: () => area };
    const { c } = component({ bubbles: { 5: b } });

    c.target = { ...c.target, id: 5 };
    await c.startEdit();

    assert.equal(c.editingId, 5);
    assert.equal(area.focused, 1);
});

test('foco volta para a bolha depois de confirmar o Apagar', () => {
    const b = bubble(5, { body: 'oi', revoke: '' });
    const { c, calls } = component({ bubbles: { 5: b } });

    c.target = { ...c.target, id: 5 };
    c.revoke();

    assert.deepEqual(calls, [['revoke', 5]]);
    assert.equal(b.focused, 1);
});

test('digitar no texto limpa o aviso da edição', () => {
    const { c } = component();

    c.editNotice = 'aviso';
    c.clearNotice();

    assert.equal(c.editNotice, '');
});

test('abrir B antes do quadro de A: só B se posiciona', async () => {
    const item = { focused: 0, getClientRects: () => [1], focus() { this.focused += 1; } };
    const menu = { offsetWidth: 100, offsetHeight: 50, getClientRects: () => [1], querySelectorAll: () => [item] };
    const mk = (id) => ({ dataset: { messageMenu: String(id) }, querySelector: () => ({ getBoundingClientRect: () => ({ top: 0, bottom: 10, right: 200 }), setAttribute() {} }) });
    const { c } = component({ bubbles: {} });
    const frames = [];

    c.$refs = { actions: menu };
    c.$root.closest = () => null;
    globalThis.window.innerWidth = 1000;
    globalThis.window.innerHeight = 800;
    globalThis.requestAnimationFrame = (fn) => frames.push(fn);
    const a = c.openActions(mk(1), null);
    await new Promise((r) => setImmediate(r));
    const b = c.openActions(mk(2), null);
    await new Promise((r) => setImmediate(r));
    frames.splice(0).forEach((fn) => fn());
    await Promise.all([a, b]);
    await new Promise((r) => setImmediate(r));
    frames.splice(0).forEach((fn) => fn());
    await new Promise((r) => setImmediate(r));
    globalThis.requestAnimationFrame = (fn) => fn();

    assert.equal(item.focused, 1);
    assert.equal(c.target.id, 2);
    assert.equal(c.actionsPlaced, true);
    assert.equal(c.actionsStyle.includes('visibility:hidden'), false);
});

test('cancelar o Apagar devolve o foco à bolha só para abridor do menu da bolha com o menu fechado', () => {
    const b = bubble(5, { body: 'oi', revoke: '' });
    const { c } = component({ bubbles: { 5: b } });

    c.target = { ...c.target, id: 5 };
    c.actionsOpen = false;
    c.confirmCancelled({ target: { closest: () => ({}) } });
    c.confirmCancelled({ target: { closest: () => null } });
    c.actionsOpen = true;
    c.confirmCancelled({ target: { closest: () => ({}) } });

    assert.equal(b.focused, 1);
});

test('startEdit não foca se a edição mudou durante a espera', async () => {
    const area = { focused: 0, getClientRects: () => [1], focus() { this.focused += 1; } };
    const b = { ...bubble(5, { body: 'oi', edit: '' }), querySelector: () => area };
    const { c } = component({ bubbles: { 5: b } });

    c.target = { ...c.target, id: 5 };
    c.$nextTick = async () => { c.editingId = null; };
    await c.startEdit();

    assert.equal(area.focused, 0);
});

test('closeAll sem nada aberto não mexe no estado', () => {
    const { c } = component();

    c.open = false;
    c.actionsOpen = false;
    c.barOpen = false;
    const seq = c.openSeq;
    c.closeAll();

    assert.equal(c.openSeq, seq);
});

test('closeAll com a barra de reações aberta a fecha', () => {
    const { c } = component();

    c.barOpen = true;
    c.closeAll();

    assert.equal(c.barOpen, false);
});
