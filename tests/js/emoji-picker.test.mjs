import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Arnês do seletor de emoji: captura a fábrica do Alpine com `document`/`window` falsos. A carga (`load`) é trocada por uma
// promessa controlada, porque `import('emoji-picker-element')` não roda em `node --test`.
const factories = {};
const handlers = {};

const originals = Object.fromEntries(['document', 'window'].map((n) => [n, globalThis[n]]));

globalThis.document = {
    addEventListener: (event, handler) => { handlers[event] = handler; },
    documentElement: { classList: { contains: () => false } },
};
globalThis.window = { Alpine: { data: (name, factory) => { factories[name] = factory; } } };

await import('../../resources/js/emoji-picker.js');
handlers['alpine:init']();

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else Object.defineProperty(globalThis, nome, { value: original, configurable: true, writable: true });
    }
});

class PickerFalso {
    static criados = [];

    constructor(opcoes) {
        this.opcoes = opcoes;
        this.classList = { add() {}, remove() {} };
        this.listeners = {};
        PickerFalso.criados.push(this);
    }

    addEventListener(evento, handler) { this.listeners[evento] = handler; }
}

function novo() {
    const filhos = [];
    const despachos = [];
    const objeto = factories.emojiPicker();
    objeto.$refs = { panel: { appendChild: (el) => filhos.push(el) } };
    objeto.$nextTick = async () => {};
    objeto.$dispatch = (nome, detalhe) => despachos.push([nome, detalhe]);
    PickerFalso.criados = [];

    return { objeto, filhos, despachos };
}

test('Esc-sem-emoji: escolha vazia não fecha o seletor nem insere nada', () => {
    const { objeto, despachos } = novo();
    objeto.open = true;

    objeto.pick('');

    assert.equal(objeto.open, true);
    assert.deepEqual(despachos, []);
});

test('emoji escolhido fecha o seletor e despacha emoji-insert com o caractere', () => {
    const { objeto, despachos } = novo();
    objeto.open = true;

    objeto.pick('😀');

    assert.equal(objeto.open, false);
    assert.deepEqual(despachos, [['emoji-insert', '😀']]);
});

test('Esc com o seletor aberto fecha só ele e devolve o foco ao campo', () => {
    const { objeto, despachos } = novo();
    let consumido = false;
    objeto.open = true;

    objeto.close(true, { preventDefault: () => { consumido = true; } });

    assert.equal(objeto.open, false);
    assert.equal(consumido, true);
    assert.deepEqual(despachos, [['composer-focus', undefined]]);
});

test('dois show() durante a carga criam um seletor só', async () => {
    const { objeto, filhos } = novo();
    let liberar;
    let chamadasDaCarga = 0;
    objeto.load = () => {
        chamadasDaCarga += 1;

        return new Promise((resolve) => { liberar = resolve; });
    };
    objeto.picker = null;
    const painel = { getClientRects: () => [1], appendChild: (el) => filhos.push(el) };
    objeto.$refs = { panel: painel };

    const primeiro = objeto.show();
    const segundo = objeto.show();
    liberar({ Picker: PickerFalso, i18n: {} });
    await Promise.all([primeiro, segundo]);

    assert.equal(chamadasDaCarga, 1);
    assert.equal(PickerFalso.criados.length, 1);
    assert.equal(PickerFalso.criados[0].opcoes.dataSource, '/vendor/emoji/pt.json'); // sem isto a biblioteca busca os dados numa CDN
    assert.equal(filhos.length, 1);
});

test('carga que falha deixa o próximo show() tentar de novo', async () => {
    const { objeto, filhos } = novo();
    let cargas = 0;
    objeto.load = () => {
        cargas += 1;

        return cargas === 1 ? Promise.reject(new Error('rede')) : Promise.resolve({ Picker: PickerFalso, i18n: {} });
    };
    objeto.picker = null;
    objeto.$refs = { panel: { getClientRects: () => [1], appendChild: (el) => filhos.push(el) } };

    await assert.rejects(objeto.show(), /rede/);
    await objeto.show();

    assert.equal(cargas, 2);
    assert.equal(PickerFalso.criados.length, 1);
    assert.equal(filhos.length, 1);
});
