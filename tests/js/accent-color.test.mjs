import assert from 'node:assert/strict';
import test from 'node:test';
import { createAccent } from '../../resources/js/accent-color.js';

function fakeDocument(palette, themeColor) {
    const meta = { content: themeColor };

    return {
        documentElement: { dataset: { accent: palette } },
        querySelector: () => meta,
        meta,
    };
}

test('accent-changed troca o data-accent e o theme-color claro na hora', () => {
    const doc = fakeDocument('oceano', '#1763D1');
    const accent = createAccent(doc);

    accent.changed({ palette: 'roxo', themeColor: '#9810FA' });

    assert.equal(doc.documentElement.dataset.accent, 'roxo');
    assert.equal(doc.meta.content, '#9810FA');
});

test('Voltar do navegador restaura o HTML velho: a cor atual volta depois do livewire:navigated', () => {
    const doc = fakeDocument('oceano', '#1763D1');
    const accent = createAccent(doc);
    accent.changed({ palette: 'roxo', themeColor: '#9810FA' });

    // O Livewire devolve a cópia guardada da página (com a cor de antes) e só então avisa que navegou.
    accent.navigate({ history: true, cached: true });
    doc.documentElement.dataset.accent = 'oceano';
    doc.meta.content = '#1763D1';
    accent.navigated();

    assert.equal(doc.documentElement.dataset.accent, 'roxo');
    assert.equal(doc.meta.content, '#9810FA');
});

test('navegação comum traz a cor do servidor e vale mais que a que esta aba conhecia', () => {
    const doc = fakeDocument('oceano', '#1763D1');
    const accent = createAccent(doc);
    accent.changed({ palette: 'roxo', themeColor: '#9810FA' });

    // Outro admin trocou para Fúcsia; a página nova já vem do servidor com ela.
    accent.navigate({ history: false, cached: false });
    doc.documentElement.dataset.accent = 'fucsia';
    doc.meta.content = '#C800DE';
    accent.navigated();

    assert.equal(doc.documentElement.dataset.accent, 'fucsia');

    // E o próximo Voltar reaplica a do servidor, não a do accent-changed antigo.
    accent.navigate({ history: true, cached: true });
    doc.documentElement.dataset.accent = 'oceano';
    accent.navigated();

    assert.equal(doc.documentElement.dataset.accent, 'fucsia');
    assert.equal(doc.meta.content, '#C800DE');
});

// Com suporte e sem reduced-motion, a cor entra dentro da View Transition (fade); a classe só vive durante ela.
const comTransicao = (reduced) => {
    const doc = fakeDocument('oceano', '#1763D1');
    const classes = new Set();
    let aplicadaDentro = null;
    doc.documentElement.classList = { add: (c) => classes.add(c), remove: (c) => classes.delete(c) };
    doc.startViewTransition = (callback) => {
        assert.ok(classes.has('accent-fade'));
        callback();
        aplicadaDentro = doc.documentElement.dataset.accent;

        return { ready: Promise.resolve(), finished: Promise.resolve() };
    };

    createAccent(doc, () => reduced).changed({ palette: 'roxo', themeColor: '#9810FA' });

    return { doc, classes, aplicadaDentro };
};

test('accent-changed com suporte troca a cor dentro da View Transition e solta a classe no fim', async () => {
    const { doc, classes, aplicadaDentro } = comTransicao(false);

    assert.equal(aplicadaDentro, 'roxo');
    assert.equal(doc.meta.content, '#9810FA');
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(classes.size, 0);
});

test('accent-changed com reduced-motion troca direto, sem View Transition', () => {
    const { doc, classes, aplicadaDentro } = comTransicao(true);

    assert.equal(aplicadaDentro, null);
    assert.equal(classes.size, 0);
    assert.equal(doc.documentElement.dataset.accent, 'roxo');
});
