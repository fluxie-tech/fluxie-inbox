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
const originals = { document: globalThis.document, window: globalThis.window, getComputedStyle: globalThis.getComputedStyle };

globalThis.document = { addEventListener: (event, handler) => { registered[event] = handler; }, activeElement: null };
globalThis.window = { Alpine: { data: (name, factory) => { registered[name] = factory; } } };

await import('../../resources/js/conversation-context-menu.js');
registered['alpine:init']();
globalThis.requestAnimationFrame = (fn) => fn();
globalThis.getComputedStyle = () => ({ getPropertyValue: () => '#fff' });

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
    delete globalThis.requestAnimationFrame;
});

function component({ bubbles = {}, area = null } = {}) {
    const calls = [];
    const c = registered.conversationContextMenu();

    c.$root = { querySelector: (selector) => bubbles[/"(\d+)"/.exec(selector)?.[1]] ?? null, closest: () => area };
    c.$wire = { $parent: { editMessage: (...a) => calls.push(['edit', ...a]), react: (...a) => calls.push(['react', ...a]), reply: (...a) => calls.push(['reply', ...a]), revoke: (...a) => calls.push(['revoke', ...a]) } };
    c.$nextTick = async () => {};
    c.$dispatch = () => {};
    c.init();

    return { c, calls };
}

function bubble(id, dataset) {
    return { dataset: { messageMenu: String(id), ...dataset }, focused: 0, focus() { this.focused += 1; } };
}

// O Salvar fica na bolha, dentro de um TranscriptPage: ali o `$wire` do evento é a página e o `$parent` dela é o Transcript,
// sem as ações (o servidor respondia 419 e o navegador pedia para recarregar). As ações vão ao Inbox guardado no `init`.
test('saveEdit chamado de dentro da página da conversa edita pelo Inbox', () => {
    const b = bubble(5, { body: 'oi', edit: '' });
    const { c, calls } = component({ bubbles: { 5: b } });

    c.$wire = { $parent: {} };
    c.editingId = 5;
    c.editText = 'texto novo';
    c.saveEdit();

    assert.deepEqual(calls, [['edit', 5, 'texto novo']]);
});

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

// Flutuantes: a bolha falsa mede, tem linha e guarda quantas vezes foi medida.
function hoverBubble(id, dataset = {}, rect = { top: 100, bottom: 140, left: 20, right: 300 }) {
    const b = { ...bubble(id, dataset), rect, measured: 0, getBoundingClientRect() { this.measured += 1; return this.rect; } };

    b.row = { querySelector: () => b };
    b.querySelector = () => null;

    return b;
}

/** Evento sobre uma bolha: `closest` responde pelo mapa de seletores. */
const over = (b, type = 'mouseover', extra = {}) => ({ type, target: { closest: (sel) => (sel === '.msg-row' ? b.row : extra[sel] ?? null) } });
const overElsewhere = (extra = {}) => ({ type: 'mouseover', target: { closest: (sel) => extra[sel] ?? null } });

function floating(opts = {}) {
    const ctx = component(opts);

    globalThis.window.innerWidth = 1000;

    return ctx;
}

test('track mostra os dois flutuantes na bolha com reação e não recalcula na mesma bolha', () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });

    c.track(over(b));
    c.track(over(b));

    assert.equal(b.measured, 1);
    assert.equal(c.hoverId, 7);
    assert.equal(c.floatMenu, true);
    assert.equal(c.floatReact, true);
    assert.equal(c.floatRound, false);
    assert.equal(c.floatMenuStyle, 'top:104px;left:264px;--bubble-bg:#fff');
    assert.equal(c.floatReactStyle, 'top:108px;left:304px');
});

test('track sem data-react mostra só o menu; com data-over-media o menu fica redondo', () => {
    const plain = hoverBubble(7, {});
    const media = hoverBubble(8, { react: '', overMedia: '' });
    const { c } = floating({ bubbles: { 7: plain, 8: media } });

    c.track(over(plain));

    assert.equal(c.floatMenu, true);
    assert.equal(c.floatReact, false);

    c.track(over(media));

    assert.equal(c.floatRound, true);
    assert.equal(c.floatMenuStyle.startsWith('top:104px;left:272px'), true);
});

test('track com o menu ou a barra abertos não move os flutuantes', () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });

    c.actionsOpen = true;
    c.track(over(b));
    c.actionsOpen = false;
    c.barOpen = true;
    c.track(over(b));

    assert.equal(b.measured, 0);
    assert.equal(c.floatMenu, false);
    assert.equal(c.hoverId, null);
});

test('track no foco do botão mínimo mostra só a reação', () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });

    c.track(over(b, 'focusin', { '[data-menu-button]': {} }));

    assert.equal(c.floatMenu, false);
    assert.equal(c.floatReact, true);
});

test('track fora das linhas esconde; sobre um flutuante mantém', () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });

    c.track(over(b));
    c.track(overElsewhere({ '[data-float]': {} }));

    assert.equal(c.floatMenu, true);
    assert.equal(c.floatReact, true);

    c.track(overElsewhere());

    assert.equal(c.floatMenu, false);
    assert.equal(c.floatReact, false);
});

test('clique no flutuante do menu abre a bolha do hoverId, pelo id', async () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });
    const float = { dataset: { float: 'menu' }, getBoundingClientRect: () => ({ top: 104, bottom: 128, left: 264, right: 296 }), setAttribute() {} };

    c.$refs = { actions: { offsetWidth: 100, offsetHeight: 50, getClientRects: () => [1], querySelectorAll: () => [] } };
    c.track(over(b));
    c.onClick({ target: { closest: (sel) => (sel === '[data-float]' ? float : null) } });
    await new Promise((r) => setImmediate(r));

    assert.equal(c.target.id, 7);
    assert.equal(c.actionsOpen, true);
    assert.equal(c.returnTo, b);
});

test('clique no flutuante com a bolha sumida esconde e não abre', () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });

    c.track(over(b));
    delete c.$root.querySelector;
    c.$root.querySelector = () => null;
    c.onClick({ target: { closest: (sel) => (sel === '[data-float]' ? { dataset: { float: 'menu' } } : null) } });

    assert.equal(c.actionsOpen, false);
    assert.equal(c.floatMenu, false);
    assert.equal(c.floatReact, false);
});

test('closeAll com só os flutuantes visíveis os esconde', () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });

    c.track(over(b));
    c.closeAll();

    assert.equal(c.floatMenu, false);
    assert.equal(c.floatReact, false);
});

test('depois do closeAll, track na mesma bolha mostra os flutuantes de novo', () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });

    c.track(over(b));
    c.closeAll();
    c.track(over(b));

    assert.equal(c.floatMenu, true);
    assert.equal(c.hoverId, 7);
});

test('clique no flutuante com a bolha deslocada reposiciona e não abre', async () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });
    const float = { dataset: { float: 'menu' }, getBoundingClientRect: () => ({ top: 104, bottom: 128, left: 264, right: 296 }), setAttribute() {} };
    const click = { target: { closest: (sel) => (sel === '[data-float]' ? float : null) } };

    c.$refs = { actions: { offsetWidth: 100, offsetHeight: 50, getClientRects: () => [1], querySelectorAll: () => [] } };
    c.track(over(b));
    b.rect = { top: 140, bottom: 180, left: 20, right: 300 };
    c.onClick(click);

    assert.equal(c.actionsOpen, false);
    assert.equal(c.floatMenuStyle.startsWith('top:144px'), true);

    c.onClick(click);
    await new Promise((r) => setImmediate(r));

    assert.equal(c.actionsOpen, true);
});

test('track com a bolha fora da área rolável não mostra o flutuante', () => {
    const b = hoverBubble(7, { react: '' });
    const area = { getBoundingClientRect: () => ({ top: 120, bottom: 500 }) };
    const { c } = floating({ bubbles: { 7: b }, area });

    c.track(over(b));

    assert.equal(c.floatMenu, false);
    assert.equal(c.floatReact, false);
});

test('untrack com a barra aberta mantém os flutuantes', () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });

    c.track(over(b));
    c.barOpen = true;
    c.untrack();

    assert.equal(c.floatMenu, true);

    c.barOpen = false;
    c.untrack();

    assert.equal(c.floatMenu, false);
});

for (const [nome, flag, fora] of [['outsideActions', 'actionsOpen', 'outsideActions'], ['outsideBar', 'barOpen', 'outsideBar']]) {
    test(`${nome} com clique fora da conversa esconde os flutuantes; dentro dela, não`, () => {
        const b = hoverBubble(7, { react: '' });
        const { c } = floating({ bubbles: { 7: b } });
        const alvo = { closest: () => null };

        c.track(over(b));
        c[flag] = true;
        c.$root.contains = (el) => el === b;
        c[fora]({ target: Object.assign(b, { closest: () => null }) });
        assert.equal(c.floatMenu, true);

        c[fora]({ target: alvo });
        assert.equal(c.floatMenu, false);
        assert.equal(c.hoverId, null);
    });
}

// Esc e foco por código: os flutuantes são do mouse.
function withButton(b) {
    const button = { dataset: { menuButton: '' }, focused: 0, focus() { this.focused += 1; }, setAttribute(k, v) { this.attrs[k] = v; }, attrs: {} };

    b.querySelector = (sel) => (sel === '[data-menu-button]' ? button : null);

    return button;
}

const flutuante = (tipo) => ({ dataset: { float: tipo }, getBoundingClientRect: () => ({ top: 104, bottom: 128, left: 264, right: 296 }), setAttribute() {} });
const esc = { stopPropagation() {} };

for (const tipo of ['menu', 'react']) {
    test(`Esc depois de abrir pelo flutuante da ${tipo === 'menu' ? 'ação' : 'reação'} devolve o foco ao botão mínimo`, async () => {
        const b = hoverBubble(7, { react: '' });
        const button = withButton(b);
        const { c } = floating({ bubbles: { 7: b } });

        c.$refs = { actions: { offsetWidth: 100, offsetHeight: 50, getClientRects: () => [1], querySelectorAll: () => [] }, bar: { offsetWidth: 100, offsetHeight: 40, getClientRects: () => [1], querySelectorAll: () => [] } };
        c.track(over(b));
        c.onClick({ target: { closest: (sel) => (sel === '[data-float]' ? flutuante(tipo) : null) } });
        await new Promise((r) => setImmediate(r));
        c.escape(esc);

        assert.equal(button.focused, 1);
        assert.equal(b.focused, 0);
    });
}

test('foco por código (Esc, focusBubble) não faz os flutuantes reaparecerem', async () => {
    const b = hoverBubble(7, { react: '' });
    const button = withButton(b);
    const { c } = floating({ bubbles: { 7: b } });

    // O foco de verdade dispara `focusin`, que chega ao `track`.
    b.focus = () => c.track(over(b, 'focusin'));
    button.focus = () => c.track(over(b, 'focusin', { '[data-menu-button]': {} }));
    c.$refs = { actions: { offsetWidth: 100, offsetHeight: 50, getClientRects: () => [1], querySelectorAll: () => [] } };
    c.track(over(b));
    c.onClick({ target: { closest: (sel) => (sel === '[data-float]' ? flutuante('menu') : null) } });
    await new Promise((r) => setImmediate(r));
    c.escape(esc);

    assert.equal(c.floatMenu, false);
    assert.equal(c.floatReact, false);

    c.target = { ...c.target, id: 7 };
    c.reply();

    assert.equal(c.floatMenu, false);
    assert.equal(c.floatReact, false);
});

test('closeActions só grava aria-expanded na âncora que é o botão mínimo', () => {
    const { c } = component();
    const gravados = [];
    const span = { dataset: { float: 'menu' }, setAttribute: (k, v) => gravados.push(['span', k, v]) };
    const botao = { dataset: { menuButton: '' }, setAttribute: (k, v) => gravados.push(['botao', k, v]) };

    c.anchor = span;
    c.closeActions();
    c.anchor = botao;
    c.closeActions();

    assert.deepEqual(gravados, [['botao', 'aria-expanded', 'false']]);
});

test('abrir o menu pelo flutuante não grava aria-expanded no span aria-hidden', async () => {
    const b = hoverBubble(7, { react: '' });
    withButton(b);
    const { c } = floating({ bubbles: { 7: b } });
    const gravados = [];
    const span = { ...flutuante('menu'), setAttribute: (k, v) => gravados.push([k, v]) };

    c.$refs = { actions: { offsetWidth: 100, offsetHeight: 50, getClientRects: () => [1], querySelectorAll: () => [] } };
    c.track(over(b));
    c.onClick({ target: { closest: (sel) => (sel === '[data-float]' ? span : null) } });
    await new Promise((r) => setImmediate(r));
    c.onClick({ target: { closest: (sel) => (sel === '[data-float]' ? span : null) } });
    await new Promise((r) => setImmediate(r));

    assert.deepEqual(gravados, []);
});

test('focusQuiet desliga o silêncio mesmo se o foco lançar', () => {
    const { c } = component();

    assert.throws(() => c.focusQuiet({ focus() { throw new Error('foco'); } }));
    assert.equal(c.quiet, false);
});

test('flutuante escondido leva display:none no próprio estilo (o x-bind:style sobrescreve o x-show)', () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });
    const hidden = (style) => style.includes('display:none');

    assert.equal(hidden(c.floatMenuStyle) && hidden(c.floatReactStyle), true, 'antes de qualquer track');

    c.track(over(b));
    assert.equal(hidden(c.floatMenuStyle) || hidden(c.floatReactStyle), false, 'visíveis');

    c.hideFloaters();
    assert.equal(hidden(c.floatMenuStyle) && hidden(c.floatReactStyle), true, 'hideFloaters');

    c.track(over(b, 'focusin', { '[data-menu-button]': {} }));
    assert.equal(hidden(c.floatMenuStyle), true, 'foco no botão mínimo esconde só o menu');
    assert.equal(hidden(c.floatReactStyle), false);

    c.untrack();
    assert.equal(hidden(c.floatMenuStyle) && hidden(c.floatReactStyle), true, 'untrack');
});

test('bolha fora da área: place esconde os dois flutuantes pelo estilo', () => {
    const b = hoverBubble(7, { react: '' });
    const { c } = floating({ bubbles: { 7: b } });

    c.$root.closest = () => ({ getBoundingClientRect: () => ({ top: 120, bottom: 975 }) });
    b.rect = { top: 100, bottom: 140, left: 20, right: 300 };
    c.place(b);

    assert.equal(c.floatMenu, false);
    assert.equal(c.floatMenuStyle.includes('display:none'), true);
    assert.equal(c.floatReactStyle.includes('display:none'), true);
});
