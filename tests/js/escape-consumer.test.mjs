import assert from 'node:assert/strict';
import test from 'node:test';
import { consumeEscape } from '../../resources/js/escape-consumer.js';

const fakeEvent = () => ({ defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } });

test('aberto: consome o Esc (marca defaultPrevented e avisa que consumiu)', () => {
    const event = fakeEvent();

    assert.equal(consumeEscape(true, event), true);
    assert.equal(event.defaultPrevented, true);
});

test('fechado: deixa o Esc passar para o painel da conversa', () => {
    const event = fakeEvent();

    assert.equal(consumeEscape(false, event), false);
    assert.equal(event.defaultPrevented, false);
});
