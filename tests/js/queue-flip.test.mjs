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

function card(top) {
    const el = { top, animations: [] };
    el.getBoundingClientRect = () => ({ top: el.top, bottom: el.top + 80 });
    el.animate = (frames) => {
        const animation = { frames, cancelled: false, cancel: () => { animation.cancelled = true; } };
        el.animations.push(animation);

        return animation;
    };

    return el;
}

function setup(items) {
    const root = { querySelector: () => ({ getBoundingClientRect: () => area }), querySelectorAll: () => items };
    const component = (name, animate) => ({ el: root, name, $wire: { animate } });

    return { morph: (animate, name = 'inbox.queue') => hooks.morph({ el: root, component: component(name, animate) }), morphed: (name = 'inbox.queue') => hooks.morphed({ el: root, component: component(name, true) }) };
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
