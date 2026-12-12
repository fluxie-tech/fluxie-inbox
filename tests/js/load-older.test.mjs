import assert from 'node:assert/strict';
import test, { after } from 'node:test';

const factories = {};
let initHandler;
const original = { document: globalThis.document, window: globalThis.window, raf: globalThis.requestAnimationFrame };

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; } };
globalThis.window = { Alpine: { data: (name, factory) => { factories[name] = factory; } } };
globalThis.requestAnimationFrame = (fn) => setTimeout(fn, 0);

await import('../../resources/js/load-older.js');
initHandler();

after(() => {
    for (const [nome, valor] of [['document', original.document], ['window', original.window], ['requestAnimationFrame', original.raf]]) {
        if (valor === undefined) delete globalThis[nome];
        else globalThis[nome] = valor;
    }
});

const rig = (loadOlder, previous = '') => {
    const list = { style: { overflowAnchor: previous } };
    const seen = [];
    const component = factories.loadOlder();

    component.$root = { closest: (selector) => (selector === '.vt-talk-list' ? list : null) };
    component.$wire = { loadOlder: () => { seen.push(list.style.overflowAnchor); return loadOlder(); } };

    return { component, list, seen };
};

const tick = () => new Promise((resolve) => setTimeout(resolve, 5));

test('durante a carga o contêiner fica sem ancoragem de rolagem e depois volta ao que era', async () => {
    const { component, list, seen } = rig(async () => {}, 'auto');

    await component.run();
    assert.deepEqual(seen, ['none']);
    assert.equal(list.style.overflowAnchor, 'none', 'só religa num quadro seguinte, depois do morph');

    await tick();
    assert.equal(list.style.overflowAnchor, 'auto');
});

test('falha da chamada também religa a ancoragem', async () => {
    const { component, list } = rig(async () => { throw new Error('rede'); });

    await assert.rejects(component.run(), /rede/);
    await tick();

    assert.equal(list.style.overflowAnchor, '');
});

test('segundo clique antes da resposta não repete a carga nem deixa a ancoragem desligada', async () => {
    let calls = 0;
    const finishers = [];
    const { component, list } = rig(() => { calls += 1; return new Promise((resolve) => { finishers.push(resolve); }); });

    const runs = [component.run(), component.run()];
    await tick();
    finishers.forEach((finish) => finish());
    await Promise.all(runs);
    await tick();

    assert.equal(calls, 1);
    assert.equal(list.style.overflowAnchor, '');
});

// Navegador falso: o rAF só roda no quadro e o layout (que reancora) vem DEPOIS dele, mas qualquer leitura/gravação de scrollTop força o layout antes.
const browser = (loadOlder) => {
    const queue = [];
    let top = -2846;
    let pending = false;
    const list = { style: { overflowAnchor: '' } };
    const layout = () => {
        if (!pending) return;
        pending = false;
        if (list.style.overflowAnchor !== 'none') top -= 3227;
    };

    Object.defineProperty(list, 'scrollTop', {
        get: () => { layout(); return top; },
        set: (value) => { layout(); top = value; },
    });

    const component = factories.loadOlder();
    component.$root = { closest: (selector) => (selector === '.vt-talk-list' ? list : null) };
    component.$wire = { loadOlder: () => loadOlder(() => { pending = true; }) };

    return {
        component,
        list,
        frame: () => { queue.splice(0).forEach((fn) => fn()); layout(); },
        withRaf: async (body) => {
            const saved = globalThis.requestAnimationFrame;
            globalThis.requestAnimationFrame = (fn) => { queue.push(fn); };
            try { await body(); } finally { globalThis.requestAnimationFrame = saved; }
        },
    };
};

test('a página antiga entra sem mover a vista quando a ancoragem religaria antes do layout', async () => {
    const { component, list, frame, withRaf } = browser(async (morph) => { morph(); });

    await withRaf(async () => {
        await component.run();
        frame();
    });

    assert.equal(list.scrollTop, -2846);
    assert.equal(list.style.overflowAnchor, '');
});

test('falha da chamada deixa a vista onde estava e religa a ancoragem', async () => {
    const { component, list, frame, withRaf } = browser(async () => { throw new Error('rede'); });

    await withRaf(async () => {
        await assert.rejects(component.run(), /rede/);
        frame();
    });

    assert.equal(list.scrollTop, -2846);
    assert.equal(list.style.overflowAnchor, '');
});
