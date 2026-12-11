import assert from 'node:assert/strict';
import test from 'node:test';
import { stage } from '../../resources/js/restore-stage.js';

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
