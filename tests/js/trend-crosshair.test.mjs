import assert from 'node:assert/strict';
import test from 'node:test';
import { nearest, step, valueText } from '../../resources/js/trend-crosshair.js';

// Cinco dias; o 2º e o 4º não têm resposta medida (sem ponto).
const days = [
    { x: 0, label: '26/10', percent: 100 },
    { x: 25, label: '27/10', percent: null },
    { x: 50, label: '28/10', percent: 50 },
    { x: 75, label: '29/10', percent: null },
    { x: 100, label: '30/10', percent: 95 },
];

test('o mouse pega o ponto medido mais próximo e pula o dia sem medição', () => {
    const cases = [
        [0, 0],
        [10, 0],
        [30, 2], // entre o dia sem medição (25) e o 28/10 (50)
        [74, 2],
        [76, 4], // o 29/10 (75) não tem ponto: o meio do caminho entre 28/10 e 30/10 é 75
        [100, 4],
    ];

    for (const [x, expected] of cases) assert.equal(nearest(days, x), expected, `x = ${x}`);
});

test('sem nenhum dia medido não há ponto para o mouse', () => {
    assert.equal(nearest([{ x: 50, label: '30/10', percent: null }], 50), null);
});

test('as setas andam entre os dias medidos e param nas pontas', () => {
    const cases = [
        [0, 'ArrowRight', 2],
        [2, 'ArrowRight', 4],
        [4, 'ArrowRight', 4],
        [4, 'ArrowLeft', 2],
        [2, 'ArrowLeft', 0],
        [0, 'ArrowLeft', 0],
        [2, 'Home', 0],
        [2, 'End', 4],
        [2, 'a', 2],
    ];

    for (const [from, key, expected] of cases) assert.equal(step(days, from, key), expected, `${from} + ${key}`);
});

test('o texto lido do ponto traz dia, valor arredondado e se ficou abaixo da meta', () => {
    assert.equal(valueText(days[2], 90), '28/10: 50%, abaixo da meta');
    assert.equal(valueText(days[4], 90), '30/10: 95%, na meta');
    assert.equal(valueText({ x: 0, label: '26/10', percent: 89.6 }, 90), '26/10: 90%, abaixo da meta');
});
