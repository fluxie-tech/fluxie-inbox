import assert from 'node:assert/strict';
import test from 'node:test';
import { clearsOnEscape } from '../../resources/js/search-escape.js';

const esc = () => ({ defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } });

test('clearsOnEscape: com termo, o Esc limpa e é consumido', () => {
    const event = esc();

    assert.equal(clearsOnEscape('maria', event), true);
    assert.equal(event.defaultPrevented, true);
});

test('clearsOnEscape: vazio ou só espaços deixa o Esc seguir para o resto da tela', () => {
    for (const value of ['', '   ']) {
        const event = esc();

        assert.equal(clearsOnEscape(value, event), false);
        assert.equal(event.defaultPrevented, false);
    }
});
