import test from 'node:test';
import assert from 'node:assert/strict';

import { showsLoadError, silencesError } from '../../resources/js/load-error.js';

const cenarios = [
    ['500 mostra', { status: 500 }, true],
    ['502 mostra', { status: 502 }, true],
    ['503 mostra', { status: 503 }, true],
    ['rede caída mostra', { failed: true }, true],
    ['419 (sessão expirada) não mostra', { status: 419 }, false],
    ['422 (validação) não mostra', { status: 422 }, false],
    ['401 não mostra', { status: 401 }, false],
    ['403 não mostra', { status: 403 }, false],
    ['404 não mostra', { status: 404 }, false],
    ['200 não mostra', { status: 200 }, false],
    ['500 de poll não mostra', { status: 500, poll: true }, false],
    ['rede caída em poll não mostra', { failed: true, poll: true }, false],
    ['sem o template do aviso não mostra (deixa o Livewire tratar)', { status: 500, hasTemplate: false }, false],
    ['rede caída sem o template não mostra', { failed: true, hasTemplate: false }, false],
    ['503 com o aviso de reinício na página não mostra', { status: 503, hasRestartOverlay: true }, false],
    ['502 com o aviso de reinício na página não mostra', { status: 502, hasRestartOverlay: true }, false],
    ['404 do proxy (text/plain) com o aviso de reinício não mostra', { status: 404, contentType: 'text/plain', hasRestartOverlay: true }, false],
    ['rede caída com o aviso de reinício não mostra', { failed: true, hasRestartOverlay: true }, false],
    ['500 com o aviso de reinício na página ainda mostra', { status: 500, hasRestartOverlay: true }, true],
];

for (const [nome, entrada, esperado] of cenarios) {
    test(nome, () => assert.equal(showsLoadError(entrada), esperado));
}

test('500 de poll não abre a página de erro do Livewire; ação da pessoa e sessão expirada seguem o caminho normal', () => {
    assert.equal(silencesError({ status: 500, poll: true }), true);
    assert.equal(silencesError({ status: 500, poll: false }), false);
    assert.equal(silencesError({ status: 419, poll: true }), false);
});
