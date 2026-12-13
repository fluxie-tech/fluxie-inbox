import assert from 'node:assert/strict';
import { test } from 'node:test';

// Alpine.data capturado do módulo, com o mínimo de DOM para o componente rodar.
let factory;
let commitHook;
let observed;
let active;
const body = {};
globalThis.MutationObserver = class { constructor(cb) { observed = cb; } observe() {} };
globalThis.window = { Alpine: { data: (name, f) => { factory = f; } }, Livewire: { hook: (name, cb) => { commitHook = cb; } } };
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
    row.$el = { querySelector: (q) => (q.includes('data-move-id="a"][data-move-dir="down"') ? buttons['a|down'] : null) };
    row.init();
    const click = () => row.remember({ target: { closest: () => ({ dataset: { moveId: 'a', moveDir: 'down' } }) } });
    const request = () => { let done; commitHook({ respond: (cb) => { done = cb; } }); return done; };
    return { row, focused, click, request };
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
