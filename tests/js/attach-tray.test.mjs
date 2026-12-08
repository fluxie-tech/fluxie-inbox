import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Arnês da bandeja de anexos: captura a fábrica do Alpine com `document`/`window` falsos e monta o objeto com um `$wire` falso.
// `mode` vem do escopo pai (`composerMode`); aqui entra direto no objeto montado.
const factories = {};
const handlers = {};

const originals = Object.fromEntries(['document', 'window', 'navigator'].map((n) => [n, globalThis[n]]));

globalThis.document = { addEventListener: (event, handler) => { handlers[event] = handler; } };
globalThis.window = { Alpine: { data: (name, factory) => { factories[name] = factory; } } };

await import('../../resources/js/attach-tray.js');
handlers['alpine:init']();

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else Object.defineProperty(globalThis, nome, { value: original, configurable: true, writable: true });
    }
});

function novo({ mode = 'reply', upload = (name, file, ok) => ok(), commit = () => {} } = {}) {
    const chamadas = [];
    const $wire = {
        $upload: (...args) => { chamadas.push(['$upload', args[1].name]); upload(...args); },
        commitUpload: (id) => { chamadas.push(['commitUpload', id]); return commit(id); },
    };
    const bandeja = factories.attachTray($wire, 7);
    bandeja.mode = mode;
    bandeja.$dispatch = (nome) => chamadas.push(['$dispatch', nome]);

    return { bandeja, chamadas, $wire };
}

const arquivo = (name, size = 10) => ({ name, size });
const uploads = (chamadas) => chamadas.filter(([nome]) => nome === '$upload');

test('arquivo acima de 16 MB avisa e não sobe', async () => {
    const { bandeja, chamadas } = novo();

    await bandeja.addFiles([arquivo('x.bin', 16 * 1024 * 1024 + 1)]);

    assert.equal(bandeja.notice, 'O arquivo x.bin passa de 16 MB.');
    assert.equal(uploads(chamadas).length, 0);
});

test('arquivo aceito confirma o upload e avisa a mudança da bandeja', async () => {
    const { bandeja, chamadas } = novo();

    await bandeja.addFiles([arquivo('foto.png')]);

    assert.deepEqual(chamadas, [['$upload', 'foto.png'], ['commitUpload', 7], ['$dispatch', 'attachments-changed']]);
});

test('falha no upload avisa o nome do arquivo', async () => {
    const { bandeja } = novo({ upload: (name, file, ok, erro) => erro() });

    await bandeja.addFiles([arquivo('foto.png')]);

    assert.equal(bandeja.notice, 'Não foi possível enviar foto.png.');
    assert.equal(bandeja.uploading, 0);
});

test('commitUpload que rejeita avisa e segue para o próximo arquivo', async () => {
    let commits = 0;
    const { bandeja, chamadas } = novo({
        commit: () => (++commits === 1 ? Promise.reject(new Error('recusado')) : undefined),
    });

    await bandeja.addFiles([arquivo('a.png'), arquivo('b.png')]);

    assert.equal(bandeja.notice, 'Não foi possível enviar a.png.');
    assert.deepEqual(chamadas, [
        ['$upload', 'a.png'], ['commitUpload', 7],
        ['$upload', 'b.png'], ['commitUpload', 7],
        ['$dispatch', 'attachments-changed'],
    ]);
    assert.equal(bandeja.uploading, 0);
});

test('no modo Nota colar arquivo é ignorado', () => {
    const { bandeja, chamadas } = novo({ mode: 'note' });
    let prevenido = false;

    bandeja.paste({ clipboardData: { files: [arquivo('foto.png')] }, preventDefault: () => { prevenido = true; } });

    assert.equal(uploads(chamadas).length, 0);
    assert.equal(prevenido, false);
});

test('no modo Nota arrastar arquivo é ignorado', () => {
    const { bandeja, chamadas } = novo({ mode: 'note' });
    bandeja.dragging = true;

    bandeja.drop({ dataTransfer: { files: [arquivo('foto.png')] } });

    assert.equal(bandeja.dragging, false);
    assert.equal(uploads(chamadas).length, 0);
});

test('no modo Nota colar texto segue normal', () => {
    const { bandeja } = novo({ mode: 'note' });
    let prevenido = false;

    bandeja.paste({ clipboardData: { files: [] }, preventDefault: () => { prevenido = true; } });

    assert.equal(prevenido, false);
});

// Upload mudo: guarda o 6º callback; o `$cancelUpload` falso solta o mais antigo da fila, como o Livewire.
function novoMudo() {
    const fila = [];
    const cancelados = [];
    const feito = novo({ upload: (name, file, ok, erro, progresso, cancelado) => { fila.push(cancelado); } });
    feito.$wire.$cancelUpload = (nome) => { cancelados.push(nome); fila.shift()?.(); };
    return { ...feito, cancelados };
}

test('offline cancela o upload preso e avisa', async () => {
    const { bandeja, chamadas, cancelados } = novoMudo();

    const envio = bandeja.addFiles([arquivo('a.png')]);
    bandeja.dropUploads();
    await envio;

    assert.equal(bandeja.uploading, 0);
    assert.equal(bandeja.notice, 'Não foi possível enviar a.png.');
    assert.deepEqual(cancelados, ['upload']);
    assert.ok(chamadas.some(([nome]) => nome === '$dispatch'));
});

test('offline com dois uploads na fila solta os dois', async () => {
    const { bandeja, cancelados } = novoMudo();

    const envios = [bandeja.addFiles([arquivo('a.png')]), bandeja.addFiles([arquivo('b.png')])];
    bandeja.dropUploads();
    await Promise.all(envios);

    assert.deepEqual(cancelados, ['upload', 'upload']);
    assert.equal(bandeja.uploading, 0);
});

test('sem rede nem chama o upload', async () => {
    Object.defineProperty(globalThis, 'navigator', { value: { onLine: false }, configurable: true });
    const { bandeja, chamadas } = novo();

    await bandeja.addFiles([arquivo('a.png')]);

    assert.equal(bandeja.notice, 'Não foi possível enviar a.png.');
    assert.equal(uploads(chamadas).length, 0);
    assert.equal(bandeja.uploading, 0);
});
