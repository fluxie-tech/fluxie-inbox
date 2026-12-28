import assert from 'node:assert/strict';
import test from 'node:test';
import { createReadOrder, formatTitle } from '../../resources/js/tab-title.js';

const casos = [
    ['sem não lidas não leva o número', 'Fila · Empresa', 0, 'Fila · Empresa'],
    ['com não lidas leva o número na frente', 'Fila · Empresa', 5, '(5) Fila · Empresa'],
    ['troca o número que já estava', '(5) Fila · Empresa', 7, '(7) Fila · Empresa'],
    ['zero tira o número que já estava', '(5) Fila · Empresa', 0, 'Fila · Empresa'],
    ['acima de 99 vira 99+', 'Fila · Empresa', 150, '(99+) Fila · Empresa'],
    ['troca o 99+ que já estava', '(99+) Fila · Empresa', 3, '(3) Fila · Empresa'],
    ['parênteses do próprio título ficam', '(Beta) Fila', 2, '(2) (Beta) Fila'],
];

for (const [nome, title, count, esperado] of casos) {
    test(nome, () => assert.equal(formatTitle(title, count), esperado));
}

test('a resposta atrasada, que contou antes de a conversa ser aberta, não desfaz o número novo', () => {
    const isLatest = createReadOrder();

    assert.deepEqual([10.5, 10.2, 10.5, 11].map(isLatest), [true, false, true, true]);
});
