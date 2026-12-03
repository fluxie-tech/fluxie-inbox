import assert from 'node:assert/strict';
import test from 'node:test';
import { MIN_BAR, barCount, bars, fill, idleBars, waveform } from '../../resources/js/audio-wave.js';

test('waveform é a média do valor absoluto de 64 blocos, normalizada pelo maior e levada a 0–100', () => {
    const samples = [...Array(64)].flatMap((_, i) => [i / 63, -i / 63]); // bloco i = média |x| = i/63
    const w = waveform(samples);
    assert.equal(w.length, 64);
    assert.equal(w[63], 100);
    assert.equal(w[0], 0);
    assert.equal(w[21], Math.round((21 / 63) * 100));
});

test('waveform de silêncio devolve 64 zeros', () => assert.deepEqual(waveform(new Array(640).fill(0)), new Array(64).fill(0)));

test('barCount cabe barras de 2 px com vão de 1,4 px', () => {
    assert.equal(barCount(2 * 10 + 1.4 * 9), 10);
    assert.equal(barCount(0), 1);
    assert.equal(barCount(NaN), 1);
    assert.equal(barCount(Infinity), 1);
});

test('bars não renormaliza: onda com pico 50 dá barra de 0,5', () => assert.equal(Math.max(...bars(new Array(64).fill(50), 10)), 0.5));

test('bars aplica o mínimo', () => assert.ok(bars(new Array(64).fill(0), 8).every((b) => b === MIN_BAR)));

test('bars reagrupa pela média', () => assert.deepEqual(bars([20, 40, 60, 80], 2), [0.3, 0.7]));

test('bars sem onda devolve só o mínimo', () => assert.deepEqual(bars([], 3), [MIN_BAR, MIN_BAR, MIN_BAR]));

test('idleBars devolve count barras todas na mesma altura baixa', () => {
    assert.deepEqual(idleBars(5), [0.3, 0.3, 0.3, 0.3, 0.3]);
});

test('fill dá a fração tocada da barra', () => {
    assert.equal(fill(0, 4, 0.5), 1);
    assert.equal(fill(3, 4, 0.5), 0);
    assert.equal(fill(2, 4, 0.625), 0.5);
    assert.equal(fill(0, 4, -1), 0);
    assert.equal(fill(3, 4, 2), 1);
    assert.equal(fill(0, 4, NaN), 0);
});
