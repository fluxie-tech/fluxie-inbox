import assert from 'node:assert/strict';
import { test } from 'node:test';
import { clearNames, closeActedToast, countRequest, hasVisibleTarget, isNear, nameNodes, whenSettled } from '../../resources/js/view-transition-guard.js';

const area = { top: 100, bottom: 700 };

for (const [name, rect, expected] of [
    ['card dentro da lista', { top: 300, bottom: 380 }, true],
    ['card cortado na borda de cima', { top: 60, bottom: 140 }, true],
    ['card logo abaixo, dentro da margem', { top: 760, bottom: 840 }, true],
    ['card logo acima, dentro da margem', { top: -20, bottom: 50 }, true],
    ['card longe abaixo', { top: 900, bottom: 980 }, false],
    ['card longe acima', { top: -400, bottom: -320 }, false],
]) {
    test(`isNear: ${name}`, () => {
        assert.equal(isNear(rect, area, 100), expected);
    });
}

test('nameNodes: lê todos os retângulos antes de escrever qualquer nome', () => {
    const log = [];
    const card = (id, rect) => {
        let name = id;
        return {
            getBoundingClientRect: () => { log.push('read'); return rect; },
            getAttribute: () => id,
            style: { get viewTransitionName() { return name; }, set viewTransitionName(v) { name = v; log.push(`write:${v}`); } },
        };
    };
    const nodes = [card('a', { top: 300, bottom: 380 }), card('b', { top: 5000, bottom: 5080 }), card('c', { top: 400, bottom: 480 })];

    nameNodes(nodes, area);

    assert.deepEqual(log, ['read', 'read', 'read', 'write:a', 'write:none', 'write:c']);
});

test('nameNodes: card que o Livewire não nomeou (transição de outro componente) fica como está', () => {
    const writes = [];
    const card = { getBoundingClientRect: () => ({ top: 5000, bottom: 5080 }), getAttribute: () => 'card-1', style: { viewTransitionName: '', }, };
    Object.defineProperty(card.style, 'viewTransitionName', { get: () => '', set: (v) => writes.push(v) });

    nameNodes([card], area);

    assert.deepEqual(writes, []);
});

test('clearNames: depois da transição nenhum card guarda nome', () => {
    const nodes = [{ style: { viewTransitionName: 'card-1' } }, { style: { viewTransitionName: 'none' } }];

    clearNames(nodes);

    assert.deepEqual(nodes.map((n) => n.style.viewTransitionName), ['', '']);
});

const target = (name, id, visible) => ({ id, getAttribute: () => name, getClientRects: () => (visible ? [1] : []) });

for (const [name, nodes, expected] of [
    ['só a coluna da conversa', [target('conversa', 'conversa', true)], false],
    ['cards da Fila escondidos (celular com a conversa aberta)', [target('conversa', 'conversa', true), target('card-1', '', false)], false],
    ['bolha nova à vista não segura o aviso', [target('conversa', 'conversa', true), target('message-9', '', true)], false],
    ['um chip à vista', [target('conversa', 'conversa', true), target('ticket-tag-1', '', true)], true],
]) {
    test(`hasVisibleTarget: ${name}`, () => {
        assert.equal(hasVisibleTarget(nodes), expected);
    });
}

// O `respond` do Livewire roda em todo fim de requisição (sucesso, superada, skip, erro); só ele baixa o contador.
test('countRequest: o contador sobe no commit e desce no respond, mesmo sem succeed nem fail', () => {
    const state = { inflight: 0, active: 0 };
    let respond;

    countRequest(state)({ respond: (fn) => { respond = fn; }, succeed: () => assert.fail('não usa succeed'), fail: () => assert.fail('não usa fail') });
    assert.equal(state.inflight, 1);

    respond();
    assert.equal(state.inflight, 0);
});

test('closeActedToast: clicar na ação do toast fecha o toast; clicar em outro lugar não', () => {
    let closed = 0;
    const toast = { _closeable: { close: () => { closed += 1; } } };

    closeActedToast({ closest: (q) => (q === '[data-flux-toast-action-button]' ? { closest: () => toast } : null) });
    closeActedToast({ closest: () => null });
    closeActedToast(undefined);

    assert.equal(closed, 1);
});

const fast = { quiet: 5, grace: 30, ceiling: 300, poll: 5 };
const elapsed = async (state, options, script) => {
    script.forEach(([ms, fn]) => setTimeout(fn, ms));
    const start = Date.now();
    await whenSettled(state, options);
    return Date.now() - start;
};

test('whenSettled: sem requisição nem transição, libera depois da tolerância', async () => {
    const ms = await elapsed({ inflight: 0, active: false }, fast, []);
    assert.ok(ms >= 28 && ms < 120, `${ms} ms`);
});

test('whenSettled: o teto só corre enquanto a resposta não veio: resposta lenta não solta o toast cedo', async () => {
    const state = { inflight: 1, active: false };
    // resposta aos 200 ms, bem depois do que seria um teto contado do clique (60 ms); sem transição, libera na tolerância
    const ms = await elapsed(state, { ...fast, ceiling: 400 }, [[200, () => { state.inflight = 0; }]]);
    assert.ok(ms >= 200 && ms < 330, `${ms} ms`);
});

test('whenSettled: respondida, sem transição começando, abre na tolerância (não espera o teto)', async () => {
    const state = { inflight: 1, active: false };
    const ms = await elapsed(state, { ...fast, ceiling: 2000 }, [[20, () => { state.inflight = 0; }]]);
    assert.ok(ms < 150, `${ms} ms`);
});

test('whenSettled: espera a transição que começa logo depois da resposta acabar', async () => {
    const state = { inflight: 1, active: false };
    const ms = await elapsed(state, fast, [
        [30, () => { state.inflight = 0; }],
        [40, () => { state.active = true; }],
        [150, () => { state.active = false; }],
    ]);
    assert.ok(ms >= 150, `${ms} ms`);
});

test('whenSettled: o teto da transição conta do início dela', async () => {
    const state = { inflight: 1, active: false };
    const ms = await elapsed(state, { ...fast, ceiling: 60, activeCeiling: 400 }, [
        [30, () => { state.inflight = 0; state.active = true; }],
        [150, () => { state.active = false; }],
    ]);
    assert.ok(ms >= 150, `${ms} ms`);
});

test('whenSettled: desiste no teto de segurança se a resposta nunca vem', async () => {
    const ms = await elapsed({ inflight: 1, active: false }, { ...fast, ceiling: 60 }, []);
    assert.ok(ms >= 55 && ms < 200, `${ms} ms`);
});
