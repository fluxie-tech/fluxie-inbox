import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Cada player guarda o próprio observer: chave não declarada no x-data vai parar no escopo mais externo e os players
// da conversa passam a dividir o mesmo `visibility`, `resizer` e `onOtherPlay`.
const factories = {};
let initHandler;

const originalDocument = globalThis.document;
const originalWindow = globalThis.window;
const originalObserver = globalThis.IntersectionObserver;
const originalResize = globalThis.ResizeObserver;

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; } };
globalThis.window = {
    localStorage: { getItem: () => null, setItem() {}, removeItem() {} },
    addEventListener() {},
    removeEventListener() {},
    Alpine: { data: (name, factory) => { factories[name] = factory; } },
};

await import('../../resources/js/audio-player.js');
initHandler();

after(() => {
    for (const [nome, original] of [['document', originalDocument], ['window', originalWindow]]) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
    globalThis.IntersectionObserver = originalObserver;
    globalThis.ResizeObserver = originalResize;
});

test('o objeto de dados declara visibility, resizer e onOtherPlay', () => {
    const player = factories.audioPlayer();

    for (const chave of ['visibility', 'resizer', 'onOtherPlay']) {
        assert.ok(chave in player, `${chave} precisa estar declarada no x-data`);
    }
});

test('o callback do IntersectionObserver desliga o próprio observer', () => {
    const criados = [];
    globalThis.IntersectionObserver = class {
        constructor(callback) { this.callback = callback; this.disconnected = false; criados.push(this); }
        observe() {}
        disconnect() { this.disconnected = true; }
    };
    globalThis.ResizeObserver = class { observe() {} disconnect() {} };

    const novo = () => {
        const player = factories.audioPlayer();
        player.$refs = { audio: { addEventListener() {} }, wave: {} };
        player.$el = { dataset: { src: '/a', inbound: '0', messageId: '1' } };
        player.prepare = () => {};
        player.init();

        return player;
    };

    // O `this` do Alpine é um proxy; aqui, para reproduzir o deslize, o último player sobrescreve as chaves do primeiro.
    const primeiro = novo();
    const segundo = novo();
    primeiro.visibility = segundo.visibility;

    criados[0].callback([{ isIntersecting: true }], criados[0]);

    assert.equal(criados[0].disconnected, true);
    assert.equal(criados[1].disconnected, false);
});

test('com data-wave o player usa a onda do servidor e a duração, e não busca o arquivo ao aparecer', () => {
    const criados = [];
    globalThis.IntersectionObserver = class {
        constructor() { criados.push(this); }
        observe() {}
        disconnect() {}
    };
    globalThis.ResizeObserver = class { observe() {} disconnect() {} };

    const onda = [...Array(64).keys()];
    const player = factories.audioPlayer();
    player.$refs = { audio: { addEventListener() {} }, wave: {} };
    player.$el = { dataset: { src: '/m/1', messageId: '1', wave: JSON.stringify(onda), seconds: '36' } };
    player.init();

    assert.deepEqual(player.wave, onda);
    assert.equal(player.duration, 36);
    assert.equal(criados.length, 0);
});

test('com onda guardada no navegador o player não busca nem decodifica: só põe a URL ao preparar', async () => {
    const criados = [];
    globalThis.IntersectionObserver = class {
        constructor() { criados.push(this); }
        observe() {}
        disconnect() {}
    };
    globalThis.ResizeObserver = class { observe() {} disconnect() {} };

    const storage = globalThis.window.localStorage;
    const getItem = storage.getItem;
    const fetchOriginal = globalThis.fetch;
    let buscas = 0;
    storage.getItem = (chave) => (chave === 'fluxie-wave2:7' ? JSON.stringify({ wave: [10, 50, 90], duration: 12.5 }) : null);
    globalThis.fetch = async () => { buscas++; throw new Error('não deveria buscar'); };

    try {
        const audio = { addEventListener() {}, src: '' };
        const player = factories.audioPlayer();
        player.$refs = { audio, wave: {} };
        player.$el = { dataset: { src: '/m/7', messageId: '7' } };
        player.init();

        assert.deepEqual(player.wave, [10, 50, 90]);
        assert.equal(player.duration, 12.5);
        assert.equal(criados.length, 0);

        await player.prepare();

        assert.equal(buscas, 0);
        assert.equal(audio.src, '/m/7');
        assert.equal(player.blobUrl, '');
    } finally {
        storage.getItem = getItem;
        globalThis.fetch = fetchOriginal;
    }
});

test('dotStyle põe a bolinha na fração tocada', () => {
    const player = factories.audioPlayer();
    player.duration = 40;
    player.current = 10;

    assert.equal(player.dotStyle, 'left:25%');
});

test('seekTo com onda do servidor, antes de tocar, já move a posição e a bolinha', () => {
    globalThis.IntersectionObserver = class { observe() {} disconnect() {} };
    globalThis.ResizeObserver = class { observe() {} disconnect() {} };

    const player = factories.audioPlayer();
    player.$refs = { audio: { addEventListener() {}, paused: true, currentTime: 0 }, wave: {} };
    player.$el = { dataset: { src: '/m/1', messageId: '1', wave: JSON.stringify([...Array(64).keys()]), seconds: '40' } };
    player.init();
    player.seekTo(0.25);

    assert.equal(player.current, 10);
    assert.equal(player.dotStyle, 'left:25%');
});

test('seekKey com onda do servidor, antes de tocar, anda a partir de current e respeita a duração', () => {
    globalThis.IntersectionObserver = class { observe() {} disconnect() {} };
    globalThis.ResizeObserver = class { observe() {} disconnect() {} };

    const player = factories.audioPlayer();
    player.$refs = { audio: { addEventListener() {}, paused: true, currentTime: 0 }, wave: {} };
    player.$el = { dataset: { src: '/m/1', messageId: '1', wave: JSON.stringify([...Array(64).keys()]), seconds: '40' } };
    player.init();
    const seta = (key) => player.seekKey({ key, preventDefault() {} });

    seta('ArrowRight');
    seta('ArrowRight');
    assert.equal(player.current, 10);
    assert.equal(player.dotStyle, 'left:25%');

    player.current = 38;
    seta('ArrowRight');
    assert.equal(player.current, 40);

    player.current = 2;
    seta('ArrowLeft');
    seta('ArrowLeft');
    assert.equal(player.current, 0);
});

test('destruído durante o download não cria o blob', async () => {
    globalThis.IntersectionObserver = class { observe() {} disconnect() {} };
    globalThis.ResizeObserver = class { observe() {} disconnect() {} };

    const fetchOriginal = globalThis.fetch;
    const createObjectURLOriginal = URL.createObjectURL;
    const audioContextOriginal = globalThis.window.AudioContext;
    let blobs = 0;
    let contextos = 0;
    let liberaResposta;
    globalThis.fetch = () => new Promise((resolve) => { liberaResposta = resolve; });
    URL.createObjectURL = () => { blobs++; return 'blob:x'; };
    globalThis.window.AudioContext = class { constructor() { contextos++; } };

    try {
        const audio = { addEventListener() {}, paused: true, pause() {}, src: '' };
        const player = factories.audioPlayer();
        player.$refs = { audio, wave: {} };
        player.$el = { dataset: { src: '/m/9', messageId: '9' } };
        player.init();

        const pronto = player.prepare();
        player.destroy();
        liberaResposta({ ok: true, headers: { get: () => null }, arrayBuffer: () => Promise.resolve(new ArrayBuffer(8)) });
        await pronto;

        assert.equal(blobs, 0);
        assert.equal(contextos, 0);
        assert.equal(audio.src, '');
    } finally {
        globalThis.fetch = fetchOriginal;
        URL.createObjectURL = createObjectURLOriginal;
        globalThis.window.AudioContext = audioContextOriginal;
    }
});
