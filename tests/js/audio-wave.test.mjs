import assert from 'node:assert/strict';
import test from 'node:test';
import { barCount, bars, compact, envelope, fill, idleBars } from '../../resources/js/audio-wave.js';

const perto = (a, b, tol = 1e-9) => assert.ok(Math.abs(a - b) < tol, `${a} != ${b}`);

test('envelope é o RMS de cada trecho', () => {
    assert.deepEqual(envelope([1, -1, 1, -1], 2), [1, 1]);
    envelope(new Array(400).fill(0.3), 4).forEach((v) => perto(v, 0.3));
});

test('envelope usa RMS e não o pico', () => {
    const amostras = new Array(100).fill(0.3);
    amostras[50] = 1;
    perto(envelope(amostras, 1)[0], 0.3148, 1e-4);
});

test('barCount cabe barras de 3 px com vão de 2 px', () => {
    assert.equal(barCount(0), 1);
    assert.equal(barCount(4), 1);
    assert.equal(barCount(8), 2);
    assert.equal(barCount(238), 48);
    assert.equal(barCount(NaN), 1);
});

test('bars reagrupa, normaliza pelo maior e aplica o mínimo', () => {
    assert.deepEqual(bars([0.1, 0.2, 0.4], 3), [0.25, 0.5, 1]);
    assert.deepEqual(bars([], 5), new Array(5).fill(0.12));
    assert.deepEqual(bars([0, 0], 2), [0.12, 0.12]);
    assert.equal(bars([0.01, 1], 2)[0], 0.12);
});

test('idleBars devolve count barras todas na mesma altura baixa', () => {
    assert.deepEqual(idleBars(5), [0.3, 0.3, 0.3, 0.3, 0.3]);
});

test('compact devolve 64 inteiros de 0 a 99 com o pico em 99', () => {
    const out = compact(Array.from({ length: 512 }, (_, i) => (i % 50) / 50));
    assert.equal(out.length, 64);
    out.forEach((v) => assert.ok(Number.isInteger(v) && v >= 0 && v <= 99));
    assert.equal(Math.max(...out), 99);
});

test('compact de envelope todo zero devolve 64 zeros', () => {
    assert.deepEqual(compact(new Array(512).fill(0)), new Array(64).fill(0));
});

test('bars da versão curta é igual chamado duas vezes', () => {
    const short = compact(Array.from({ length: 512 }, (_, i) => Math.abs(Math.sin(i / 7))));
    assert.deepEqual(bars(short, 40), bars([...short], 40));
});

test('fill dá a fração tocada da barra', () => {
    assert.equal(fill(0, 4, 0.5), 1);
    assert.equal(fill(3, 4, 0.5), 0);
    assert.equal(fill(2, 4, 0.625), 0.5);
    assert.equal(fill(0, 4, -1), 0);
    assert.equal(fill(3, 4, 2), 1);
});

test('fill e barCount tratam valor não finito', () => {
    assert.equal(fill(0, 4, NaN), 0);
    assert.equal(barCount(Infinity), 1);
});

test('envelope com poucas amostras', () => {
    assert.deepEqual(envelope([], 4), []);
    assert.equal(envelope([0.1, 0.2, 0.3], 512).length, 3);
});

test('bars com menos envelope que barras repete o vizinho', () => {
    assert.deepEqual(bars([0.2, 0.4], 4), [0.5, 0.5, 1, 1]);
});


