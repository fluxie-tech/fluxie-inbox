import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { createClock, label, onVisibility } from '../../resources/js/relative-time.js';

const table = JSON.parse(readFileSync(new URL('../Fixtures/wait-label.json', import.meta.url), 'utf8'));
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

    clock.add(() => {});
    assert.equal(started.length, 2);
});

test('quem sai deixa de receber o tique, e sair duas vezes não para o dos outros', () => {
    const { stopped, timers } = fakeTimers();
    const clock = createClock(30000, timers);

    const seen = [];

    const offA = clock.add(() => seen.push('a'));
    clock.add(() => seen.push('b'));
    offA();
    offA();
    clock.tick();

    assert.equal(stopped.length, 0);
    assert.deepEqual(seen, ['b']);
});

// O servidor escreve estes mesmos textos (App\Support\WaitLabel::narrow): a tabela é a de tests/Unit/WaitLabelTest.php.
test('o texto do navegador é o que o servidor escreve no card', () => {
    for (const { seconds, text } of table) {
        assert.equal(label(at(seconds), NOW), text, `${seconds} s`);
    }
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
