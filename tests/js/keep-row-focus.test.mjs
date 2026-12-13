import assert from 'node:assert/strict';
import { test } from 'node:test';

// Alpine.data capturado do módulo, com o mínimo de DOM para o componente rodar.
let factory;
const hooks = {};
let observed;
let active;
const body = {};
globalThis.MutationObserver = class { constructor(cb) { observed = cb; } observe() {} };
globalThis.getComputedStyle = () => ({ getPropertyValue: (name) => (name === '--duration-fast' ? '200ms' : ' cubic-bezier(0.22, 1, 0.36, 1) ') });
let reduced = false;
globalThis.window = { matchMedia: () => ({ matches: reduced }), Alpine: { data: (name, f) => { factory = f; } }, Livewire: { hook: (name, cb) => { hooks[name] = cb; return () => { delete hooks[name]; }; } } };
globalThis.document = {
    body,
    get activeElement() { return active; },
    addEventListener: (name, cb) => { if (name === 'alpine:init') cb(); },
};
await import('../../resources/js/keep-row-focus.js');

function setup() {
    const focused = [];
    const buttons = {
        'a|down': { disabled: false, focus: () => { focused.push('a|down'); active = buttons['a|down']; } },
    };
    const row = factory();
    const list = [];
    row.$el = { querySelector: (q) => (q.includes('data-move-id="a"][data-move-dir="down"') ? buttons['a|down'] : null), querySelectorAll: () => list };
    row.init();
    const click = () => row.remember({ target: { closest: () => ({ dataset: { moveId: 'a', moveDir: 'down' } }) } });
    const request = () => { let done; hooks.commit({ respond: (cb) => { done = cb; } }); return done; };
    return { row, focused, click, request, list };
}

// Três Enter seguidos em Setores: o foco cai no body a cada morph e tem de voltar ao botão, mesmo com a resposta anterior já dada.
test('keepRowFocus: o botão guardado sobrevive a respostas em sequência e devolve o foco a cada morph', async () => {
    const { row, focused, click, request } = setup();

    for (let i = 0; i < 3; i++) {
        click();
        const done = request();
        active = body;
        observed();
        done();
        await new Promise((resolve) => setTimeout(resolve, 5));
    }

    assert.deepEqual(focused, ['a|down', 'a|down', 'a|down']);
    assert.equal(row.saved, null);
});

test('keepRowFocus: clique sem mudança na lista não deixa o botão guardado para uma mutação alheia', async () => {
    const { row, focused, click, request } = setup();

    click();
    request()();
    await new Promise((resolve) => setTimeout(resolve, 5));
    active = body;
    observed();

    assert.equal(row.saved, null);
    assert.deepEqual(focused, []);
});

// Rajada: o clique 2 e o 3 esperam a resposta do 1 e só então viram requisição; a resposta do 1 não pode apagar o botão guardado.
test('keepRowFocus: clique feito depois do envio sobrevive à resposta anterior', async () => {
    const { row, focused, click, request } = setup();

    click();
    const first = request();
    click();
    active = body;
    observed();
    first();
    await new Promise((resolve) => setTimeout(resolve, 5));
    assert.notEqual(row.saved, null);

    const second = request();
    active = body;
    observed();
    second();
    await new Promise((resolve) => setTimeout(resolve, 5));

    assert.deepEqual(focused, ['a|down', 'a|down']);
    assert.equal(row.saved, null);
});

// Rajada pelo move() real: a resposta do commit 2 não pode apagar o botão que o commit 3 ainda precisa para devolver o foco.
for (const clicks of [2, 3, 5]) {
    test(`keepRowFocus: ${clicks} cliques rápidos devolvem o foco ao botão em cada resposta`, async () => {
        const { row, focused, click, request } = setup();
        const responses = [];
        row.$wire = { move: () => new Promise((resolve) => { const done = request(); responses.push(() => { active = body; observed(); done(); resolve(); }); }) };

        for (let i = 0; i < clicks; i++) { click(); row.move('a', 'down'); }
        for (let i = 0; i < clicks; i++) {
            await new Promise((r) => setTimeout(r, 0));
            responses[i]();
            await new Promise((r) => setTimeout(r, 5));
        }

        assert.equal(focused.length, clicks);
        assert.equal(row.saved, null);
    });
}

// O Livewire junta duas ações iguais na fila (mesmo método e mesmos parâmetros) e engole o clique repetido: o próximo move só sai depois da resposta do anterior.
test('keepRowFocus: cliques seguidos chamam o move um depois do outro', async () => {
    const { row } = setup();
    const calls = [];
    const pending = [];
    row.$wire = { move: (...args) => { calls.push(args); return new Promise((resolve) => pending.push(resolve)); } };

    for (let i = 0; i < 3; i++) row.move(7, 'down');
    await new Promise((r) => setTimeout(r, 0));
    assert.equal(calls.length, 1);

    for (let i = 1; i <= 3; i++) {
        pending[i - 1]();
        await new Promise((r) => setTimeout(r, 0));
        assert.equal(calls.length, Math.min(i + 1, 3));
    }
    assert.deepEqual(calls, [[7, 'down'], [7, 'down'], [7, 'down']]);
});

// Linha falsa: o topo visual muda de lugar como o morph e a animação em curso faria.
function line(top) {
    const row = { top, animations: [], getBoundingClientRect: () => ({ top: row.top }) };
    row.animate = (frames, options) => { const animation = { frames, options, cancelled: false, cancel: () => { animation.cancelled = true; } }; row.animations.push(animation); return animation; };
    return row;
}

const respondAndMorph = (request, list, tops) => {
    const done = request();
    morph();
    list.forEach((row, i) => { row.top = tops[i]; });
    active = body;
    observed();
    done();
};
const morph = () => hooks.morph({ el: { contains: () => true } });

const flipCases = {
    'troca de duas linhas: cada uma parte do lugar antigo': { first: [0, 40, 80], last: [40, 0, 80], deltas: [-40, 40, null] },
    'linha que não mexeu não anima': { first: [0, 40], last: [0, 40], deltas: [null, null] },
    'deslocamento menor que 1 px não anima': { first: [0, 40], last: [0.4, 40.4], deltas: [null, null] },
};

for (const [name, { first, last, deltas }] of Object.entries(flipCases)) {
    test(`keepRowFocus FLIP: ${name}`, () => {
        const { row, click, request, list } = setup();
        list.push(...first.map(line));
        row.$el.querySelectorAll = () => list;

        click();
        respondAndMorph(request, list, last);

        list.forEach((r, i) => {
            if (deltas[i] === null) return assert.equal(r.animations.length, 0);
            assert.equal(r.animations.length, 1);
            assert.deepEqual(r.animations[0].frames, [{ transform: `translateY(${deltas[i]}px)` }, { transform: 'translateY(0)' }]);
            assert.deepEqual(r.animations[0].options, { duration: 200, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' });
        });
    });
}

test('keepRowFocus FLIP: linha nova, sem posição anterior, não anima', () => {
    const { row, click, request, list } = setup();
    const old = line(0);
    list.push(old);
    click();
    const done = request();
    morph();
    const fresh = line(40);
    list.push(fresh);
    old.top = 0;
    observed();
    done();

    assert.equal(fresh.animations.length, 0);
    assert.equal(old.animations.length, 0);
    assert.equal(row.first, null);
});

// Clicar de novo no meio da animação: o topo medido já tem a animação aplicada, e a animação velha sai antes de medir o lugar novo.
test('keepRowFocus FLIP: resposta no meio da animação cancela a anterior e parte da posição visual', () => {
    const { click, request, list } = setup();
    list.push(line(0), line(40));

    click();
    respondAndMorph(request, list, [40, 0]);
    const inFlight = list.map((r) => r.animations[0]);
    list[0].top = 25; // visual com a animação a meio caminho
    list[1].top = 15;

    click();
    respondAndMorph(request, list, [40, 0].map((v) => v)); // a segunda troca devolve a ordem: lugar final igual ao anterior
    assert.ok(inFlight.every((a) => a.cancelled));
    assert.deepEqual(list.map((r) => r.animations[1].frames[0].transform), ['translateY(-15px)', 'translateY(15px)']);
});

for (const [name, setReduced, clicked] of [['reduced-motion', true, true], ['sem botão de mover clicado', false, false]]) {
    test(`keepRowFocus FLIP: ${name} não anima`, () => {
        reduced = setReduced;
        const { row, click, request, list } = setup();
        list.push(line(0), line(40));
        if (clicked) click(); else row.remember({ target: { closest: () => null } });
        respondAndMorph(request, list, [40, 0]);
        reduced = false;

        assert.deepEqual(list.map((r) => r.animations.length), [0, 0]);
    });
}

// Com latência as respostas chegam uma por vez (fila serial): cada move vira um FLIP, na ordem em que o servidor respondeu.
for (const [latencies, expected] of [[[150, 150, 150], 3], [[250, 40, 250], 3]]) {
    test(`keepRowFocus FLIP: 3 moves com latência ${latencies.join('/')} ms animam 3 vezes`, async () => {
        const { row, click, request, list } = setup();
        list.push(line(0), line(40));
        let topOfA = 0;
        let call = 0;
        row.$wire = { move: () => new Promise((resolve) => setTimeout(() => { topOfA = topOfA === 0 ? 40 : 0; respondAndMorph(request, list, [topOfA, 40 - topOfA]); resolve(); }, latencies[call++] / 10)) };

        for (let i = 0; i < latencies.length; i++) { click(); row.move('a', 'down'); }
        await new Promise((r) => setTimeout(r, 100));

        assert.equal(list[0].animations.length, expected);
        assert.equal(list[1].animations.length, expected);
    });
}

// O mousedown no meio da animação pode largar o foco em <main id="conteudo">, e não no body.
test('keepRowFocus: foco que cai em #conteudo volta ao botão', () => {
    const { focused, click, request } = setup();
    click();
    request();
    active = { id: 'conteudo' };
    observed();

    assert.deepEqual(focused, ['a|down']);
});

test('keepRowFocus: destroy desliga os hooks do Livewire', () => {
    const { row } = setup();
    assert.ok(hooks.commit && hooks.morph);
    row.destroy();

    assert.equal(hooks.commit, undefined);
    assert.equal(hooks.morph, undefined);
});

// Morph de outro componente (que não contém a lista) não mede, mesmo com um move pendente.
test('keepRowFocus FLIP: morph de outro componente não anima a lista', () => {
    const { row, click, request, list } = setup();
    list.push(line(0), line(40));
    click();
    const done = request();
    hooks.morph({ el: { contains: () => false } });
    assert.equal(row.first, null);
    list.forEach((r, i) => { r.top = [40, 0][i]; });
    observed();
    done();

    assert.deepEqual(list.map((r) => r.animations.length), [0, 0]);
});

// Move sem mudança no DOM (Subir na primeira linha): a medição some no settle e não vaza para uma mutação posterior.
test('keepRowFocus FLIP: move sem mudança na lista não anima uma mutação posterior', async () => {
    const { row, click, request, list } = setup();
    list.push(line(0), line(40));
    click();
    const done = request();
    morph();
    done();
    await new Promise((r) => setTimeout(r, 5));

    list.forEach((r, i) => { r.top = [40, 0][i]; });
    observed();

    assert.equal(row.first, null);
    assert.deepEqual(list.map((r) => r.animations.length), [0, 0]);
});
