import test from 'node:test';
import assert from 'node:assert/strict';
import { pressMs } from '../../resources/js/press-feedback.js';

const cenarios = [
    ['segundos minificados do build', '.2s', 200],
    ['segundos do getComputedStyle', '0.2s', 200],
    ['milissegundos do dev', '200ms', 200],
    ['lista: vale a primeira', '0.32s, 0.1s', 320],
    ['movimento reduzido (quase zero)', '0.00001s', 0.01],
    ['vazio cai no padrão', '', 200],
    ['zero cai no padrão', '0s', 200],
];

for (const [nome, entrada, esperado] of cenarios) {
    test(`pressMs: ${nome}`, () => {
        assert.ok(Math.abs(pressMs(entrada) - esperado) < 1e-6);
    });
}
