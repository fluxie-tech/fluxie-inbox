import assert from 'node:assert/strict';
import test from 'node:test';
import { createClock, label, onVisibility } from '../../resources/js/relative-time.js';

const NOW = Date.parse('2026-11-07T12:00:00Z');
const at = (seconds) => new Date(NOW - seconds * 1000).toISOString();

function fakeTimers() {
    const started = [];
    const stopped = [];
    return {
        started,
        stopped,
        timers: {
            setInterval(fn, ms) {
                const id = { fn, ms };
                started.push(id);
                return id;
            },
            clearInterval(id) {
                stopped.push(id);
            },
        },
    };
}

test('o relógio compartilhado usa um intervalo só para todos', () => {
    const { started, timers } = fakeTimers();
    const clock = createClock(30000, timers);
    const seen = [];

    clock.add(() => seen.push('a'));
    clock.add(() => seen.push('b'));
    clock.add(() => seen.push('c'));

    assert.equal(started.length, 1);
    assert.equal(started[0].ms, 30000);

    clock.tick();
    assert.deepEqual(seen, ['a', 'b', 'c']);
});

test('o último a sair para o intervalo e o próximo cria outro', () => {
    const { started, stopped, timers } = fakeTimers();
    const clock = createClock(30000, timers);

    const off = clock.add(() => {});
    off();

    assert.equal(stopped.length, 1);
    assert.equal(clock.size(), 0);

    clock.add(() => {});
    assert.equal(started.length, 2);
});

test('sair duas vezes não para o intervalo dos outros', () => {
    const { stopped, timers } = fakeTimers();
    const clock = createClock(30000, timers);

    const offA = clock.add(() => {});
    clock.add(() => {});
    offA();
    offA();

    assert.equal(stopped.length, 0);
    assert.equal(clock.size(), 1);
});

// O servidor escreve estes mesmos textos (App\Support\WaitLabel::narrow, testado em tests/Unit/WaitLabelTest.php).
test('o texto curto do navegador é o que o servidor escreve no card', () => {
    assert.equal(label(at(0), 'narrow', NOW), 'há 0 seg.');
    assert.equal(label(at(5), 'narrow', NOW), 'há 5 seg.');
    assert.equal(label(at(59), 'narrow', NOW), 'há 59 seg.');
    assert.equal(label(at(60), 'narrow', NOW), 'há 1 min.');
    assert.equal(label(at(12 * 60), 'narrow', NOW), 'há 12 min.');
    assert.equal(label(at(59 * 60), 'narrow', NOW), 'há 59 min.');
    assert.equal(label(at(3600), 'narrow', NOW), 'há 1 h');
    assert.equal(label(at(23 * 3600 + 3540), 'narrow', NOW), 'há 23 h');
    assert.equal(label(at(86400), 'narrow', NOW), 'há 1 dia');
    assert.equal(label(at(2 * 86400), 'narrow', NOW), 'há 2 dias');
    assert.equal(label(at(40 * 86400), 'narrow', NOW), 'há 40 dias');
});

test('instante no futuro não vira tempo negativo', () => {
    assert.equal(label(new Date(NOW + 300000).toISOString(), 'narrow', NOW), 'há 0 seg.');
});

test('um inscrito que lança não impede os outros de receber o tique', (t) => {
    const { timers } = fakeTimers();
    const clock = createClock(30000, timers);
    const seen = [];
    t.mock.method(console, 'error', () => {});

    clock.add(() => {
        throw new Error('falhou');
    });
    clock.add(() => seen.push('depois'));

    clock.tick();
    assert.deepEqual(seen, ['depois']);
});

test('a volta à aba recalcula só quando ela fica visível', () => {
    let ticks = 0;
    const clock = { tick: () => ticks++ };

    onVisibility('hidden', clock);
    assert.equal(ticks, 0);

    onVisibility('visible', clock);
    assert.equal(ticks, 1);
});
