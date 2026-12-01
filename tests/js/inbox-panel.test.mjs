import assert from 'node:assert/strict';
import test from 'node:test';
import { hasTypedText } from '../../resources/js/inbox-panel.js';

test('painel sem texto digitado fecha com Esc', () => {
    assert.equal(hasTypedText([]), false);
    assert.equal(hasTypedText(['', '   ', null, undefined]), false);
});

test('texto digitado segura o Esc (só o Cancelar descarta)', () => {
    assert.equal(hasTypedText(['', 'cliente pediu retorno amanhã']), true);
});
