import assert from 'node:assert/strict';
import test, { after } from 'node:test';

const factories = {};
let initHandler;
const original = { document: globalThis.document, window: globalThis.window, raf: globalThis.requestAnimationFrame, observer: globalThis.MutationObserver };

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; } };
globalThis.window = { Alpine: { data: (name, factory) => { factories[name] = factory; } } };
globalThis.requestAnimationFrame = (fn) => setTimeout(fn, 0);

await import('../../resources/js/load-older.js');
initHandler();

after(() => {
    for (const [nome, valor] of [['document', original.document], ['window', original.window], ['requestAnimationFrame', original.raf], ['MutationObserver', original.observer]]) {
        if (valor === undefined) delete globalThis[nome];
        else globalThis[nome] = valor;
    }
});

const rig = (loadOlder, previous = '') => {
    const SEL = '[wire\\:id]';
    const ref = { top: 0, isConnected: true, getClientRects: () => [1], getBoundingClientRect() { return { top: this.top }; } };
    const noBox = { getClientRects: () => [], getBoundingClientRect: () => ({ top: 0 }) };
    const above = { matches: (selector) => selector === SEL, querySelectorAll: () => [noBox, ref] };
    // display: contents: a raiz da página não tem caixa, o rect vem zerado.
    const page = { previousElementSibling: above, getBoundingClientRect: () => ({ top: 0 }) };
    const anchor = { isConnected: true, top: 216, getBoundingClientRect() { return { top: this.top }; }, closest: (selector) => (selector === SEL ? page : null) };
    const list = { style: { overflowAnchor: previous }, scrollTop: -2163, querySelector: () => anchor };
    const seen = [];
    const component = factories.loadOlder();

    component.$root = { closest: (selector) => (selector === '.vt-talk-list' ? list : null) };
    component.$wire = { loadOlder: () => { seen.push(list.style.overflowAnchor); return loadOlder(); } };

    return { component, list, seen, anchor, page, ref };
};

const observers = [];
const fire = () => observers.filter((o) => o.live).forEach((o) => o.callback());

globalThis.MutationObserver = class {
    constructor(callback) { this.callback = callback; this.live = false; observers.push(this); }
    observe() { this.live = true; }
    disconnect() { this.live = false; }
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

test('o separador que sai no .lead não move a vista: a rolagem compensa a diferença uma vez', async () => {
    const { component, list, anchor } = rig(async () => {});

    await component.run();
    anchor.top = 192;
    list.scrollTop = -2139;
    fire();
    assert.equal(list.scrollTop, -2163);

    anchor.top = 180;
    fire();
    assert.equal(list.scrollTop, -2163);
});

test('mutação sem mudança da âncora não mexe na rolagem', async () => {
    const { component, list } = rig(async () => {});

    await component.run();
    fire();

    assert.equal(list.scrollTop, -2163);
    component.stopHold();
});

test('âncora que saiu do DOM: desconecta sem mexer na rolagem', async () => {
    const { component, list, anchor } = rig(async () => {});

    await component.run();
    anchor.isConnected = false;
    anchor.top = 100;
    fire();

    assert.equal(list.scrollTop, -2163);
    assert.equal(observers.at(-1).live, false);
});

test('sem página acima não observa e não mexe na rolagem', async () => {
    const { component, list, page } = rig(async () => {});
    page.previousElementSibling = null;
    const before = observers.length;

    await component.run();

    assert.equal(observers.length, before);
    assert.equal(list.scrollTop, -2163);
});

test('rolagem do usuário não é desfeita', async () => {
    const { component, list, anchor, ref } = rig(async () => {});

    await component.run();
    ref.top -= 300;
    anchor.top -= 300;
    list.scrollTop += 300;
    fire();

    assert.equal(list.scrollTop, -1863);
    component.stopHold();
});

test('raiz contents com rect zero não serve de referência', async () => {
    const { component, list, anchor, ref } = rig(async () => {});

    await component.run();
    // A raiz fica sempre em 0: se fosse a referência, o top na janela contaria como mudança.
    ref.top -= 300;
    anchor.top -= 300;
    fire();

    assert.equal(list.scrollTop, -2163);
    component.stopHold();
});

test('segundo clique: corrige o .lead mesmo com mutações anteriores sem mudança de rel', async () => {
    const { component, list, anchor, ref } = rig(async () => {});

    await component.run();
    ref.top -= 500;
    anchor.top -= 500;
    fire();
    assert.equal(list.scrollTop, -2163);

    anchor.top -= 24;
    fire();
    assert.equal(list.scrollTop, -2187);

    fire();
    assert.equal(list.scrollTop, -2187);
});

test('novo clique desconecta o observer anterior', async () => {
    const { component } = rig(async () => {});

    await component.run();
    const first = observers.at(-1);
    await tick();
    await component.run();

    assert.equal(first.live, false);
    assert.equal(observers.at(-1).live, true);
    component.stopHold();
});
