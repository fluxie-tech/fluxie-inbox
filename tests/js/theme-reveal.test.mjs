import assert from 'node:assert/strict';
import test from 'node:test';
import { centerOrigin, revealOrigin, shouldReveal } from '../../resources/js/theme-reveal.js';

const rect = { left: 100, top: 200, width: 40, height: 20 };

// Mouse: o ponto do clique; teclado (detail 0): o centro do controle. O raio vai até o canto mais distante da tela.
const origens = {
    'clique no meio': [{ clientX: 500, clientY: 300, detail: 1 }, { width: 1000, height: 600 }, { x: 500, y: 300, radius: Math.hypot(500, 300) }],
    'teclado: centro do controle': [{ clientX: 0, clientY: 0, detail: 0 }, { width: 1000, height: 600 }, { x: 120, y: 210, radius: Math.hypot(880, 390) }],
    'canto superior esquerdo': [{ clientX: 0, clientY: 0, detail: 1 }, { width: 1000, height: 600 }, { x: 0, y: 0, radius: Math.hypot(1000, 600) }],
    'canto inferior direito': [{ clientX: 1000, clientY: 600, detail: 1 }, { width: 1000, height: 600 }, { x: 1000, y: 600, radius: Math.hypot(1000, 600) }],
    'tela estreita (celular)': [{ clientX: 350, clientY: 40, detail: 1 }, { width: 390, height: 844 }, { x: 350, y: 40, radius: Math.hypot(350, 804) }],
};

for (const [nome, [click, view, esperado]] of Object.entries(origens)) {
    test(`revealOrigin: ${nome}`, () => {
        assert.deepEqual(revealOrigin(click, rect, view), esperado);
    });
}

const base = { supported: true, reduced: false, recent: true, wasDark: false, willBeDark: true };
const decisoes = {
    'claro para escuro, com clique': [base, true],
    'sem suporte a View Transitions': [{ ...base, supported: false }, false],
    'reduced-motion': [{ ...base, reduced: true }, false],
    'sem clique recente (sistema, navegação)': [{ ...base, recent: false }, false],
    'tema efetivo não muda (Sistema com o SO já escuro)': [{ ...base, wasDark: true }, false],
};

for (const [nome, [entrada, esperado]] of Object.entries(decisoes)) {
    test(`shouldReveal: ${nome}`, () => {
        assert.equal(shouldReveal(entrada), esperado);
    });
}

test('centerOrigin: a paleta revela do centro da tela até o canto', () => {
    assert.deepEqual(centerOrigin({ width: 1000, height: 600 }), { x: 500, y: 300, radius: Math.hypot(500, 300) });
});
