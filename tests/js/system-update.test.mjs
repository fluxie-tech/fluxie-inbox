import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isComingUp, restartMessage, updateText, createRestartGuard } from '../../resources/js/system-update.js';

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
    const log = { show: 0, reload: 0, notify: 0, ticks: [] };
    const guard = createRestartGuard({
        checkUp: () => Promise.resolve(answers.length > 1 ? answers.shift() : answers[0]),
        reload: () => log.reload++,
        show: () => log.show++,
        notify: () => log.notify++,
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

test('falha passageira avisa que a ação não terminou, uma vez; queda confirmada não usa esse aviso', async () => {
    const blip = harness([true]);
    blip.guard.failed();
    await flush();
    assert.equal(blip.log.notify, 1);

    const down = harness([false, false, true]);
    down.guard.failed();
    await flush();
    down.log.ticks.shift()();
    await flush();
    assert.equal(down.log.notify, 0);
});

test('o texto do aviso diz "Sem conexão" quando o navegador está offline e "Reiniciando" no resto', () => {
    assert.equal(restartMessage(true), 'Reiniciando o sistema. A página volta sozinha.');
    assert.equal(restartMessage(false), 'Sem conexão. A página volta sozinha.');
});

test('show() que lança uma vez não para o ciclo: a próxima volta reexibe e recarrega quando o /up responde', async () => {
    const log = { shows: 0, reload: 0, ticks: [] };
    const answers = [false, false, true];
    const guard = createRestartGuard({
        checkUp: () => Promise.resolve(answers.shift()),
        reload: () => log.reload++,
        show: () => {
            if (log.shows++ === 0) {
                throw new Error('showPopover falhou');
            }
        },
        notify: () => {},
        schedule: (fn) => log.ticks.push(fn),
    });
    guard.failed();
    await flush();
    assert.equal(log.ticks.length, 1, 'agendou a próxima volta mesmo com o erro');
    log.ticks.shift()();
    await flush();
    assert.deepEqual([log.shows, log.reload], [2, 1]);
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

// checkUp controlável: cada chamada cria uma promessa que o teste resolve quando quiser.
function deferredHarness() {
    const calls = [];
    const log = { reload: 0, ticks: [] };
    const guard = createRestartGuard({
        checkUp: () => new Promise((resolve) => calls.push(resolve)),
        reload: () => log.reload++,
        show: () => {},
        schedule: (fn) => log.ticks.push(fn),
    });
    return { guard, log, calls };
}

test('dois ciclos com a consulta anterior ainda pendente: só uma consulta ao /up', async () => {
    const { guard, log, calls } = deferredHarness();
    guard.failed();
    calls[0](false); // queda confirmada, o primeiro ciclo consulta de novo
    await flush();
    calls[1](false); // ciclo termina sem subir e agenda o próximo
    await flush();
    const tick = log.ticks.shift();
    tick();
    tick();
    await flush();
    assert.equal(calls.length, 3);
});

test('ciclo antigo que acha o /up no ar depois do reload: não recarrega de novo', async () => {
    const { guard, log, calls } = deferredHarness();
    guard.failed();
    calls[0](false);
    await flush();
    calls[1](false);
    await flush();
    const tick = log.ticks.shift();
    tick();
    calls[2](true);
    await flush();
    tick();
    calls[3]?.(true);
    await flush();
    assert.equal(log.reload, 1);
});

test('reinício anunciado: a tela só é coberta quando o app cai, e recarrega quando ele volta', async () => {
    const { guard, log } = harness([true, true, false, false, true]);
    guard.watch();
    guard.watch();
    await flush();
    assert.equal(log.ticks.length, 1, 'uma vigília só');
    log.ticks.shift()();
    await flush();
    assert.deepEqual([log.show, log.reload], [0, 0], 'app no ar (baixando a imagem): ninguém é interrompido');
    log.ticks.shift()();
    await flush();
    assert.deepEqual([log.show, log.reload], [1, 0], 'caiu');
    log.ticks.shift()();
    await flush();
    assert.equal(log.reload, 1);
});

test('atualização desfeita: a vigília para e uma queda seguinte não é atribuída a ela', async () => {
    const { guard, log } = harness([true, false]);
    guard.watch();
    await flush();
    guard.unwatch();
    log.ticks.shift()();
    await flush();
    assert.deepEqual([log.show, log.ticks.length], [0, 0]);
});

test('ação que falha durante a vigília não a interrompe', async () => {
    const { guard, log } = harness([true, true, false, false]);
    guard.watch();
    await flush();
    guard.failed();
    await flush();
    log.ticks.shift()();
    await flush();
    assert.equal(log.show, 1);
});

test('a faixa diz o que esperar em cada momento e some sem atualização', () => {
    assert.match(updateText('running', 0), /Pode continuar usando/);
    assert.match(updateText('restarting', 12), /em 12 s/);
    assert.match(updateText('restarting', 0), /a qualquer momento/);
    assert.equal(updateText('idle', 0), '');
    assert.equal(updateText(undefined, 0), '');
});
