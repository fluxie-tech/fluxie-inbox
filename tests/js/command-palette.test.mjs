import assert from 'node:assert/strict';
import test from 'node:test';
import { actionEvent, escapeCloses, isShortcut, stepActive } from '../../resources/js/command-palette.js';

test('stepActive: circular nos dois sentidos', () => {
    assert.equal(stepActive(0, 3, 'ArrowDown'), 1);
    assert.equal(stepActive(2, 3, 'ArrowDown'), 0);
    assert.equal(stepActive(0, 3, 'ArrowUp'), 2);
    assert.equal(stepActive(1, 3, 'ArrowUp'), 0);
});

test('stepActive: sem seleção, descer vai ao primeiro e subir ao último', () => {
    assert.equal(stepActive(-1, 3, 'ArrowDown'), 0);
    assert.equal(stepActive(-1, 3, 'ArrowUp'), 2);
});

test('stepActive: lista vazia não seleciona nada', () => {
    assert.equal(stepActive(-1, 0, 'ArrowDown'), -1);
    assert.equal(stepActive(0, 0, 'ArrowUp'), -1);
});

test('isShortcut: Ctrl+K e ⌘K, em qualquer caixa, e nada com Alt ou Shift', () => {
    assert.equal(isShortcut({ ctrlKey: true, metaKey: false, altKey: false, shiftKey: false, key: 'k' }), true);
    assert.equal(isShortcut({ ctrlKey: false, metaKey: true, altKey: false, shiftKey: false, key: 'K' }), true);
    assert.equal(isShortcut({ ctrlKey: false, metaKey: false, altKey: false, shiftKey: false, key: 'k' }), false);
    assert.equal(isShortcut({ ctrlKey: true, metaKey: false, altKey: true, shiftKey: false, key: 'k' }), false);
    assert.equal(isShortcut({ ctrlKey: true, metaKey: false, altKey: false, shiftKey: true, key: 'k' }), false);
    assert.equal(isShortcut({ ctrlKey: true, metaKey: false, altKey: false, shiftKey: false, key: 'j' }), false);
});

test('shortcutLabel: ⌘K no Mac e no iOS, Ctrl K no resto', async () => {
    const { shortcutLabel } = await import('../../resources/js/command-palette.js');

    assert.equal(shortcutLabel('MacIntel'), '⌘K');
    assert.equal(shortcutLabel('iPhone'), '⌘K');
    assert.equal(shortcutLabel('Win32'), 'Ctrl K');
    assert.equal(shortcutLabel('Linux x86_64'), 'Ctrl K');
    assert.equal(shortcutLabel(undefined), 'Ctrl K');
});

test('escapeCloses: Esc com a busca aberta fecha de qualquer lugar; fechada, não faz nada', () => {
    assert.equal(escapeCloses(true, 'Escape'), true);
    assert.equal(escapeCloses(false, 'Escape'), false);
    assert.equal(escapeCloses(true, 'Enter'), false);
});

test('afterContent: com o campo já na janela roda na hora', async () => {
    const { afterContent } = await import('../../resources/js/command-palette.js');
    let ran = 0;

    afterContent({ querySelector: () => ({}) }, () => ran++, class {});

    assert.equal(ran, 1);
});

test('afterContent: sem o campo espera o conteúdo chegar e roda uma vez', async () => {
    const { afterContent } = await import('../../resources/js/command-palette.js');
    let input = null;
    let ran = 0;
    let notify = null;
    let disconnected = false;

    class Watcher {
        constructor(callback) {
            notify = callback;
        }
        observe() {}
        disconnect() {
            disconnected = true;
        }
    }

    afterContent({ querySelector: () => input }, () => ran++, Watcher);
    assert.equal(ran, 0);

    notify();
    assert.equal(ran, 0);

    input = {};
    notify();
    assert.equal(ran, 1);
    assert.equal(disconnected, true);
});

test('actionEvent: assumir e encerrar avisam o Inbox, nova conversa leva o telefone, o resto não vira evento', () => {
    assert.deepEqual(actionEvent('claim', undefined, '15'), { name: 'ticket-shortcut', detail: { action: 'claim', ticketId: 15 } });
    assert.deepEqual(actionEvent('close', undefined, '15'), { name: 'ticket-shortcut', detail: { action: 'close', ticketId: 15 } });
    assert.deepEqual(actionEvent('close', undefined), { name: 'ticket-shortcut', detail: { action: 'close' } });
    assert.deepEqual(actionEvent('new', '(16) 99752-4950'), { name: 'start-conversation', detail: { phone: '(16) 99752-4950' } });
    assert.deepEqual(actionEvent('new', undefined), { name: 'start-conversation', detail: {} });
    assert.equal(actionEvent('theme', undefined), null);
});
