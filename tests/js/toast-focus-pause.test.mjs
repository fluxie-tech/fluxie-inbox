import assert from 'node:assert/strict';
import { test } from 'node:test';
import { focusPauseEvent } from '../../resources/js/toast-focus-pause.js';

test('o foco que entra no aviso pausa como o mouse', () => {
    assert.equal(focusPauseEvent('focusin'), 'mouseenter');
});

for (const [name, state, expected] of [
    ['o foco sai do aviso', {}, 'mouseleave'],
    ['o foco passa para outro botão do mesmo aviso', { toInside: true }, null],
    ['o mouse está sobre o aviso', { hovering: true }, null],
]) {
    test(`foco que sai: ${name}`, () => {
        assert.equal(focusPauseEvent('focusout', state), expected);
    });
}
