import test from 'node:test';
import assert from 'node:assert/strict';

import { slideDirection } from '../../resources/js/slide-direction.js';

const cenarios = {
    'avançar pelo botão (nova entrada no histórico)': [{ url: 'http://x/primeiros-passos', history: false, cached: false }, 'forward'],
    'voltar pelo histórico do navegador': [{ url: 'http://x/primeiros-passos', history: true, cached: true }, 'back'],
    'recarregar (não há navegação, nem evento)': [undefined, null],
    'evento sem detalhe de histórico': [{}, 'forward'],
};

for (const [nome, [detail, esperado]] of Object.entries(cenarios)) {
    test(`direção do slide: ${nome}`, () => {
        assert.equal(slideDirection(detail), esperado);
    });
}
