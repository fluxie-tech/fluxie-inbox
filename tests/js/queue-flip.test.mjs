import assert from 'node:assert/strict';
import { test } from 'node:test';

// Hooks do Livewire capturados do módulo; o resto do DOM é falso, com o mínimo para medir e deslizar.
const hooks = {};
let reduced = false;
globalThis.getComputedStyle = () => ({ getPropertyValue: (name) => (name === '--duration-fast' ? '200ms' : ' ease-out ') });
globalThis.window = { matchMedia: () => ({ matches: reduced }), Livewire: { hook: (name, cb) => { hooks[name] = cb; } } };
globalThis.document = { hidden: false, addEventListener: () => {} };
await import('../../resources/js/queue-flip.js');

const area = { top: 100, bottom: 700 };

function animatable(el) {
    el.animations = [];
    el.animate = (frames) => {
        const handlers = {};
        const animation = { frames, cancelled: false, addEventListener: (type, cb) => { handlers[type] = cb; }, fire: (type) => handlers[type]?.() };
        animation.cancel = () => { animation.cancelled = true; animation.fire('cancel'); };
        el.animations.push(animation);

        return animation;
    };

    return el;
}

// O clone do card como o navegador o entrega: com os atributos do Livewire e do Alpine, que o fantasma tem de perder.
function clone() {
    const ghost = animatable({ style: {}, classes: ['queue-card', 'queue-card--compact'], removed: false, querySelectorAll: () => [] });
    ghost.attributes = ['class', 'type', 'wire:click', 'wire:key', 'x-on:click', 'x-bind:aria-current', 'aria-label', 'aria-current', 'id', 'data-testid'].map((name) => ({ name }));
    ghost.classList = { replace: (from, to) => { ghost.classes = ghost.classes.map((c) => (c === from ? to : c)); } };
    ghost.removeAttribute = (name) => { ghost.attributes = ghost.attributes.filter((a) => a.name !== name); };
    ghost.remove = () => { ghost.removed = true; };

    return ghost;
}

function card(top) {
    const el = animatable({ top, isConnected: true });
    el.getBoundingClientRect = () => ({ top: el.top, bottom: el.top + 80 });
    el.cloneNode = () => (el.ghost = clone());

    return el;
}

function setup(items) {
    const layer = { children: [], append(ghost) { this.children.push(ghost); } };
    const list = { scrollTop: 50, getBoundingClientRect: () => area, querySelector: () => layer };
    const root = { querySelector: () => list, querySelectorAll: () => items };
    const component = (name, animate) => ({ el: root, name, $wire: { animate } });

    return {
        layer,
        morph: (animate, name = 'inbox.queue') => hooks.morph({ el: root, component: component(name, animate) }),
        morphed: (name = 'inbox.queue') => hooks.morphed({ el: root, component: component(name, true) }),
    };
}

for (const [name, conditions, slides] of [
    ['a Fila pediu animar', { animate: true }, true],
    ['o servidor não pediu animar (0 ou mais de 20 mudanças)', { animate: false }, false],
    ['reduced-motion ligado', { animate: true, reduced: true }, false],
    ['aba escondida', { animate: true, hidden: true }, false],
    ['outro componente', { animate: true, component: 'inbox.conversation' }, false],
]) {
    test(`queue-flip: ${name} ${slides ? 'desliza o card que mudou de lugar' : 'troca seco'}`, () => {
        reduced = conditions.reduced ?? false;
        document.hidden = conditions.hidden ?? false;
        const moved = card(200);
        const { morph, morphed } = setup([moved]);

        morph(conditions.animate, conditions.component);
        moved.top = 280;
        morphed(conditions.component);

        assert.equal(moved.animations.length, slides ? 1 : 0);
    });
}

test('queue-flip: o card desliza do lugar antigo ao novo (delta = topo antigo - topo novo)', () => {
    reduced = false;
    document.hidden = false;
    const moved = card(200);
    const { morph, morphed } = setup([moved]);

    morph(true);
    moved.top = 280;
    morphed();

    assert.equal(moved.animations[0].frames[0].transform, 'translateY(-80px)');
    assert.equal(moved.animations[0].frames[1].transform, 'translateY(0)');
});

test('queue-flip: só os cards perto da área deslizam; os longe trocam secos', () => {
    reduced = false;
    document.hidden = false;
    const near = card(300);
    const far = card(5000);
    const { morph, morphed } = setup([near, far]);

    morph(true);
    near.top = 380;
    far.top = 5080;
    morphed();

    assert.deepEqual([near.animations.length, far.animations.length], [1, 0]);
});

test('queue-flip: o morph de outro componente entre o morph e o morphed da Fila não cancela o deslize', () => {
    reduced = false;
    document.hidden = false;
    const moved = card(200);
    const { morph, morphed } = setup([moved]);

    morph(true);
    morph(false, 'inbox.conversation');
    moved.top = 280;
    morphed();

    assert.equal(moved.animations.length, 1);
});

test('queue-flip: uma mudança no meio da animação cancela a corrente e parte do topo visual', () => {
    reduced = false;
    document.hidden = false;
    const moved = card(200);
    const { morph, morphed } = setup([moved]);

    morph(true);
    moved.top = 280;
    morphed();
    // 40 px é onde o card está a meio do primeiro deslize.
    moved.top = 240;
    morph(true);
    moved.top = 100;
    morphed();

    assert.equal(moved.animations[0].cancelled, true);
    assert.equal(moved.animations[1].frames[0].transform, 'translateY(140px)');
});

test('queue-flip: o card que sai deixa um fantasma no lugar antigo, sem o que o Livewire e o Alpine lêem, inerte e sem clique', () => {
    reduced = false;
    document.hidden = false;
    const leaving = card(300);
    const items = [leaving];
    const { layer, morph, morphed } = setup(items);

    morph(true);
    leaving.isConnected = false;
    items.length = 0;
    morphed();

    const ghost = layer.children[0];
    assert.equal(layer.children.length, 1);
    // 300 (topo na tela) - 100 (topo da lista) + 50 (rolagem) = 250 dentro da lista.
    assert.equal(ghost.style.top, '250px');
    assert.equal(ghost.style.pointerEvents, 'none');
    assert.equal(ghost.inert, true);
    assert.deepEqual(ghost.classes, ['queue-card-ghost', 'queue-card--compact']);
    assert.deepEqual(ghost.attributes.map((a) => a.name), ['class', 'type']);
    assert.deepEqual(ghost.animations[0].frames, [{ opacity: 1, transform: 'scaleY(1)' }, { opacity: 0, transform: 'scaleY(0.6)' }]);
});

for (const end of ['finish', 'cancel']) {
    test(`queue-flip: o fantasma se remove no ${end} da animação`, () => {
        reduced = false;
        document.hidden = false;
        const leaving = card(300);
        const items = [leaving];
        const { morph, morphed } = setup(items);

        morph(true);
        leaving.isConnected = false;
        items.length = 0;
        morphed();
        leaving.ghost.animations[0].fire(end);

        assert.equal(leaving.ghost.removed, true);
    });
}

test('queue-flip: a rodada seguinte cancela a animação do fantasma e ele some', () => {
    reduced = false;
    document.hidden = false;
    const leaving = card(300);
    const items = [leaving];
    const { morph, morphed } = setup(items);

    morph(true);
    leaving.isConnected = false;
    items.length = 0;
    morphed();
    morph(true);
    morphed();

    assert.equal(leaving.ghost.removed, true);
});

for (const [name, top, conditions] of [
    ['o card longe da área não medido', 5000, { animate: true }],
    ['reduced-motion ligado', 300, { animate: true, reduced: true }],
    ['o servidor não pediu animar', 300, { animate: false }],
]) {
    test(`queue-flip: sem fantasma: ${name}`, () => {
        reduced = conditions.reduced ?? false;
        document.hidden = false;
        const leaving = card(top);
        const items = [leaving];
        const { layer, morph, morphed } = setup(items);

        morph(conditions.animate);
        leaving.isConnected = false;
        items.length = 0;
        morphed();

        assert.equal(layer.children.length, 0);
    });
}

test('queue-flip: o card novo perto da área entra com o inverso da saída; o longe e o que só chegou perto não', () => {
    reduced = false;
    document.hidden = false;
    const farBefore = card(5000);
    const items = [farBefore];
    const { morph, morphed } = setup(items);
    const fresh = card(300);
    const freshFar = card(6000);

    morph(true);
    items.push(fresh, freshFar);
    farBefore.top = 400;
    morphed();

    assert.deepEqual([fresh.animations.length, freshFar.animations.length, farBefore.animations.length], [1, 0, 0]);
    assert.deepEqual(fresh.animations[0].frames, [{ opacity: 0, transform: 'scaleY(0.6)' }, { opacity: 1, transform: 'scaleY(1)' }]);
});
