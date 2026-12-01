import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isComingUp, createRestartGuard } from '../../resources/js/system-update.js';

test('sem rede e respostas do proxy enquanto o app reinicia contam como "ainda subindo"', () => {
    assert.equal(isComingUp(0, null), true);
    assert.equal(isComingUp(502, 'text/html'), true);
    assert.equal(isComingUp(503, null), true);
    assert.equal(isComingUp(504, null), true);
});

test('o 404 do proxy (text/plain) conta; o 404 do app (HTML ou JSON) não', () => {
    assert.equal(isComingUp(404, 'text/plain; charset=utf-8'), true);
    assert.equal(isComingUp(404, null), true);
    assert.equal(isComingUp(404, 'text/html; charset=UTF-8'), false);
    assert.equal(isComingUp(404, 'application/json'), false);
});

test('erros do próprio app seguem o caminho normal do Livewire', () => {
    for (const status of [403, 419, 422, 500]) {
        assert.equal(isComingUp(status, 'text/html'), false, String(status));
    }
});

function harness(answers) {
    const log = { show: 0, reload: 0, ticks: [] };
    const guard = createRestartGuard({
        checkUp: () => Promise.resolve(answers.length > 1 ? answers.shift() : answers[0]),
        reload: () => log.reload++,
        show: () => log.show++,
        schedule: (fn) => log.ticks.push(fn),
    });
    return { guard, log };
}
const flush = () => new Promise((r) => setImmediate(r));

test('falha passageira (o /up responde de primeira): sem aviso e sem recarregar', async () => {
    const { guard, log } = harness([true]);
    guard.failed();
    await flush();
    assert.deepEqual([log.show, log.reload, log.ticks.length], [0, 0, 0]);
});

test('caiu e voltou: mostra o aviso e recarrega exatamente uma vez', async () => {
    const { guard, log } = harness([false, false, true]);
    guard.failed();
    guard.failed();
    await flush();
    assert.equal(log.show, 1);
    log.ticks.shift()();
    await flush();
    assert.equal(log.reload, 1);
    assert.equal(log.show, 2, 'reexibe a cada ciclo (wire:navigate pode escondê-lo)');
});

test('ciclos sobrepostos: um só recarregamento', async () => {
    const { guard, log } = harness([false, false, true]);
    guard.failed();
    await flush();
    const tick = log.ticks.shift();
    tick();
    tick();
    await flush();
    assert.equal(log.reload, 1);
});
