import assert from 'node:assert/strict';
import test from 'node:test';
import { centerOrigin, installThemeReveal, revealOrigin, shouldReveal } from '../../resources/js/theme-reveal.js';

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

// O wrapper de `Flux.applyAppearance` com o <html> falso: o Livewire apaga a classe `dark` ao navegar, e o tema aplicado não pode depender dela.
function montar({ escuro }) {
    const ouvintes = {};
    const classes = new Set(escuro ? ['dark'] : []);
    const root = { classList: { contains: (c) => classes.has(c), add: (c) => classes.add(c), remove: (c) => classes.delete(c) }, style: { setProperty() {} } };
    const aplicados = [];
    const transicoes = [];
    const win = {
        innerWidth: 1000,
        innerHeight: 600,
        matchMedia: () => ({ matches: false }),
        Flux: { applyAppearance: (aparencia) => aplicados.push(aparencia) },
    };
    const doc = {
        documentElement: root,
        addEventListener: (nome, fn) => { ouvintes[nome] = fn; },
        startViewTransition: (fn) => {
            transicoes.push(fn);
            fn();

            return { ready: Promise.resolve(), finished: Promise.resolve() };
        },
    };

    globalThis.window = win;
    installThemeReveal(win, doc);

    const clicar = () => ouvintes.click({ clientX: 10, clientY: 10, detail: 1, target: { getBoundingClientRect: () => rect } });

    return { win, root, aplicados, transicoes, clicar };
}

const navegacoes = {
    'escuro, navega pelo menu, segue escuro: sem círculo': [true, 'dark', false],
    'claro, navega pelo menu, segue claro: sem círculo': [false, 'light', false],
    'escuro, troca para claro pelo controle: círculo': [true, 'light', true],
    'claro, troca para escuro pelo controle: círculo': [false, 'dark', true],
};

for (const [nome, [escuro, aparencia, anima]] of Object.entries(navegacoes)) {
    test(`installThemeReveal: ${nome}`, () => {
        const { win, root, aplicados, transicoes, clicar } = montar({ escuro });

        clicar();

        // O Livewire troca de página e tira a classe; o Flux reaplica o tema salvo (o mesmo, no caso da navegação).
        root.classList.remove('dark');
        const reaplicar = anima ? aparencia : (escuro ? 'dark' : 'light');
        win.Flux.applyAppearance(reaplicar);

        assert.equal(transicoes.length, anima ? 1 : 0);
        assert.deepEqual(aplicados, [reaplicar]);
    });
}
