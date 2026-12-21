import assert from 'node:assert/strict';
import test from 'node:test';
import { scrollDirection } from '../../resources/js/queue-scroll.js';

test('no topo (até a altura do cabeçalho) é sempre para cima', () => {
    assert.equal(scrollDirection(200, 40), 'up');
    assert.equal(scrollDirection(0, 56), 'up');
});

test('passado o cabeçalho, desce e sobe pelo sentido', () => {
    assert.equal(scrollDirection(100, 140), 'down');
    assert.equal(scrollDirection(300, 260), 'up');
});

test('sem folga para rolar o cabeçalho não esconde (evita o pisca-pisca)', () => {
    assert.equal(scrollDirection(100, 140, { room: 120 }), 'up');
    assert.equal(scrollDirection(100, 140, { room: 400 }), 'down');
});

test('tremida menor que o passo não muda nada', () => {
    assert.equal(scrollDirection(100, 105), null);
});
