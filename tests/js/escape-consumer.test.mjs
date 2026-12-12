import assert from 'node:assert/strict';
import test from 'node:test';
import { consumeEscape, consumeOwnEscape } from '../../resources/js/escape-consumer.js';

const fakeEvent = (target = null) => ({ target, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } });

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

test('painel com diálogo dentro: o Esc do diálogo, ou já consumido, não fecha o painel', () => {
    const fromDialog = fakeEvent({ closest: (selector) => (selector === 'dialog' ? {} : null) });
    const consumed = fakeEvent({ closest: () => null });
    consumed.preventDefault();

    assert.equal(consumeOwnEscape(true, fromDialog), false);
    assert.equal(fromDialog.defaultPrevented, false);
    assert.equal(consumeOwnEscape(true, consumed), false);
});

test('painel com diálogo dentro: Esc do próprio painel o fecha', () => {
    const event = fakeEvent({ closest: () => null });

    assert.equal(consumeOwnEscape(true, event), true);
    assert.equal(event.defaultPrevented, true);
});
