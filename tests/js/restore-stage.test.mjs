import assert from 'node:assert/strict';
import test from 'node:test';
import { stage, view } from '../../resources/js/restore-stage.js';

const steps = (...states) => states.map((state, i) => ({ key: `k${i}`, label: `Passo ${i + 1}`, state }));

test('a etapa é a que está em andamento, a que falhou, a seguinte à última feita, ou a última ao concluir', () => {
    const cases = [
        ['running', steps('done', 'running', 'pending'), 2, 1],
        ['running', steps('done', 'done', 'pending'), 3, 2],
        ['failed', steps('done', 'failed', 'pending'), 2, 1],
        ['done', steps('done', 'done', 'done'), 3, 3],
        ['running', steps('pending', 'pending', 'pending'), 1, 0],
    ];

    for (const [status, list, current, done] of cases) {
        assert.deepEqual(stage({ status, steps: list }), { current, total: 3, done, label: `Passo ${current}` });
    }
});

test('sem passos não há etapa', () => {
    assert.equal(stage({ status: 'idle', steps: [] }), null);
});

test('falha antes de qualquer etapa não tem etapa: não afirma que algo estava em andamento', () => {
    assert.equal(stage({ status: 'failed', steps: steps('pending', 'pending') }), null);
    assert.equal(stage({ status: 'running', steps: steps('pending', 'pending') }).current, 1);
});

test('a barra e o texto lido dizem o mesmo número: as etapas feitas', () => {
    const cases = [
        ['running', steps('done', 'running', 'pending'), { now: 1, max: 3, text: '1 de 3 etapas feitas. Agora: Passo 2' }],
        ['failed', steps('done', 'done', 'failed'), { now: 2, max: 3, text: '2 de 3 etapas feitas. Falhou em: Passo 3' }],
        ['done', steps('done', 'done', 'done'), { now: 3, max: 3, text: 'Concluído' }],
    ];

    for (const [status, list, esperado] of cases) {
        const { bar } = view({ status, title: 'Restaurando backup', kind: 'restore', steps: list });

        assert.deepEqual({ now: bar.now, max: bar.max, text: bar.text }, esperado);
    }
});

test('concluída, a página não fala mais de etapa nem do gerúndio do andamento', () => {
    const state = { status: 'done', title: 'Restaurando backup', kind: 'restore', steps: steps('done', 'done') };

    assert.deepEqual(view(state).live, null);
    assert.equal(view(state).heading, 'Restauração do banco');
    assert.equal(view({ ...state, kind: 'reset' }).heading, 'Zerar o sistema');
    assert.equal(view({ ...state, status: 'running', steps: steps('done', 'running') }).heading, 'Restaurando backup');
    assert.deepEqual(view({ ...state, status: 'running', steps: steps('done', 'running') }).live, { count: 'Etapa · 2 de 2', label: 'Passo 2' });
});
