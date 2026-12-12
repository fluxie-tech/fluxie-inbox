import assert from 'node:assert/strict';
import test from 'node:test';
import { isTypingTarget, keepsKeyNav, shortcutFor, shouldListen, stepCard } from '../../resources/js/queue-keys.js';

const press = (key, extra = {}) => ({ key, target: { tagName: 'BODY' }, ...extra });

test('cada tecla vira a sua ação, em qualquer caixa', () => {
    const table = { j: 'next', J: 'next', k: 'prev', K: 'prev', e: 'close', E: 'close', a: 'claim', A: 'claim', r: 'reply', R: 'reply', '?': 'help', x: null, Enter: null };

    for (const [key, action] of Object.entries(table)) {
        assert.equal(shortcutFor(press(key)), action, key);
    }

    assert.equal(shortcutFor(press('?', { shiftKey: true })), 'help');
});

test('Ctrl, Alt e Meta anulam o atalho, menos o AltGr do teclado brasileiro', () => {
    const altGr = (on) => ({ getModifierState: (name) => on && name === 'AltGraph' });

    assert.equal(shortcutFor(press('j', { ctrlKey: true })), null);
    assert.equal(shortcutFor(press('j', { altKey: true })), null);
    assert.equal(shortcutFor(press('j', { metaKey: true })), null);
    assert.equal(shortcutFor(press('j', { ctrlKey: true, altKey: true })), null);
    assert.equal(shortcutFor(press('j', { ctrlKey: true, altKey: true, ...altGr(false) })), null);
    assert.equal(shortcutFor(press('?', { ctrlKey: true, altKey: true, ...altGr(true) })), 'help');
    assert.equal(shortcutFor(press('?', { metaKey: true, ctrlKey: true, altKey: true, ...altGr(true) })), null);
});

test('repetição, composição, evento já tratado e alvo de digitação não disparam', () => {
    assert.equal(shortcutFor(press('j', { repeat: true })), null);
    assert.equal(shortcutFor(press('j', { isComposing: true })), null);
    assert.equal(shortcutFor(press('j', { defaultPrevented: true })), null);
    assert.equal(shortcutFor(press('j', { target: { tagName: 'TEXTAREA' } })), null);
});

test('quais elementos são alvo de digitação', () => {
    const table = [
        [{ tagName: 'INPUT', type: 'text' }, true],
        [{ tagName: 'INPUT', type: 'search' }, true],
        [{ tagName: 'INPUT' }, true],
        [{ tagName: 'INPUT', type: 'checkbox' }, false],
        [{ tagName: 'INPUT', type: 'radio' }, false],
        [{ tagName: 'INPUT', type: 'button' }, false],
        [{ tagName: 'TEXTAREA' }, true],
        [{ tagName: 'SELECT' }, true],
        [{ tagName: 'DIV', isContentEditable: true }, true],
        [{ tagName: 'DIV', getAttribute: () => 'combobox' }, true],
        [{ tagName: 'DIV', getAttribute: () => 'textbox' }, true],
        [{ tagName: 'BUTTON', getAttribute: () => null }, false],
        [{ tagName: 'A', getAttribute: () => null }, false],
        [null, false],
    ];

    for (const [el, expected] of table) {
        assert.equal(isTypingTarget(el), expected, JSON.stringify(el));
    }
});

test('passos pela lista não dão a volta, e sem atual o próximo é o primeiro', () => {
    assert.equal(stepCard(3, 0, 'next'), 1);
    assert.equal(stepCard(3, 2, 'next'), 2);
    assert.equal(stepCard(3, 2, 'prev'), 1);
    assert.equal(stepCard(3, 0, 'prev'), 0);
    assert.equal(stepCard(3, -1, 'next'), 0);
    assert.equal(stepCard(3, -1, 'prev'), -1);
    assert.equal(stepCard(0, -1, 'next'), -1);
    assert.equal(stepCard(0, 0, 'prev'), -1);
});

test('o modo teclado só dura enquanto a pessoa navega com J/K (e segura Shift ou Ctrl); Tab, Enter e R devolvem o foco ao normal', () => {
    for (const key of ['j', 'J', 'k', 'K', 'Shift', 'Control', 'Alt', 'Meta']) {
        assert.equal(keepsKeyNav({ key }), true, key);
    }

    for (const key of ['Tab', 'Enter', 'r', 'R', 'e', 'a', '?', 'Escape', ' ']) {
        assert.equal(keepsKeyNav({ key }), false, key);
    }
});

test('os atalhos só escutam com a Fila ligada (data-queue-keys) e sem diálogo aberto', () => {
    const page = (...present) => ({ querySelector: (selector) => (present.includes(selector) ? {} : null) });

    assert.equal(shouldListen(page('[data-queue-keys]')), true);
    assert.equal(shouldListen(page()), false);
    assert.equal(shouldListen(page('[data-queue-keys]', 'dialog[open]')), false);
});
