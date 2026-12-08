import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Arnês do gravador: captura a fábrica do Alpine com `document`/`window` falsos e monta o objeto com um `$wire` falso.
// Um diálogo falso responde ao `askConfirm` com `dialogAnswer` ('ok' confirma, 'cancel' recusa).
const factories = {};
const handlers = {};
let dialogAnswer = 'cancel';

const originals = Object.fromEntries(['document', 'window', 'navigator', 'File', 'URL'].map((n) => [n, globalThis[n]]));

const dialog = {
    returnValue: '',
    addEventListener(event, handler) { this.onClose = handler; },
    showModal() { this.returnValue = dialogAnswer; this.onClose(); },
    querySelector: () => ({ textContent: '', hidden: false, focus() {} }),
    querySelectorAll: () => [],
};

globalThis.document = {
    addEventListener: (event, handler) => { handlers[event] = handler; },
    getElementById: (id) => (id === 'confirm-dialog' ? dialog : null),
};
globalThis.window = {
    localStorage: { getItem: () => null, setItem() {}, removeItem() {} },
    addEventListener() {},
    removeEventListener() {},
    dispatchEvent() {},
    Alpine: { data: (name, factory) => { factories[name] = factory; } },
};
globalThis.CustomEvent ??= class { constructor(type, init) { this.type = type; this.detail = init?.detail; } };

await import('../../resources/js/voice-recorder.js');
handlers['alpine:init']();

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else Object.defineProperty(globalThis, nome, { value: original, configurable: true, writable: true });
    }
});

function novo({ wire = {} } = {}) {
    const chamadas = [];
    const $wire = {
        confirmSendQuestion: null,
        $upload: (name, file, ok) => ok(),
        sendVoice: async () => true,
        dismissSendQuestion: async () => { chamadas.push('dismissSendQuestion'); },
        recording: (...args) => chamadas.push(['recording', ...args]),
        ...wire,
    };
    const gravador = factories.voiceRecorder($wire, 7);

    return { gravador, chamadas };
}

function emPrevia(opcoes) {
    globalThis.File = class { constructor(parts, name, init) { this.name = name; this.type = init?.type; } };
    globalThis.URL = { createObjectURL: () => 'blob:x', revokeObjectURL() {} };
    const { gravador, chamadas } = novo(opcoes);
    gravador.blob = { size: 1 };
    gravador.url = 'blob:x';
    gravador.phase = 'preview';

    return { gravador, chamadas };
}

test('start sem getUserMedia avisa que o navegador não grava', async () => {
    Object.defineProperty(globalThis, 'navigator', { value: { mediaDevices: {} }, configurable: true });
    const { gravador } = novo();

    await gravador.start();

    assert.equal(gravador.error, 'Este navegador não grava áudio.');
});

test('envio aceito descarta a prévia', async () => {
    const { gravador } = emPrevia();

    gravador.send();
    await new Promise((r) => setImmediate(r));

    assert.equal(gravador.phase, 'idle');
    assert.equal(gravador.blob, null);
});

test('destroy em idle não avisa o servidor', () => {
    const { gravador, chamadas } = novo();

    gravador.destroy();

    assert.deepEqual(chamadas, []);
});

test('envio recusado pelo servidor mantém a prévia', async () => {
    const { gravador } = emPrevia({ wire: { sendVoice: async () => false } });

    gravador.send();
    await new Promise((r) => setImmediate(r));

    assert.equal(gravador.phase, 'preview');
    assert.notEqual(gravador.blob, null);
    assert.equal(gravador.sending, false);
});

test('falha de rede no sendVoice destrava a prévia', async () => {
    const { gravador } = emPrevia({ wire: { sendVoice: async () => { throw new Error('rede'); } } });

    gravador.send();
    await new Promise((r) => setImmediate(r));

    assert.equal(gravador.sending, false);
    assert.equal(gravador.error, 'Não foi possível enviar o áudio. Tente de novo.');
    assert.equal(gravador.phase, 'preview');
});

test('com a pergunta pendente o retorno falso não pula o diálogo', async () => {
    dialogAnswer = 'cancel';
    const { gravador, chamadas } = emPrevia({ wire: { confirmSendQuestion: 'Colega respondeu. Enviar?', sendVoice: async () => false } });

    gravador.send();
    await new Promise((r) => setImmediate(r));

    assert.deepEqual(chamadas, ['dismissSendQuestion']);
    assert.equal(gravador.phase, 'preview');
    assert.equal(gravador.sending, false);
});

test('destroy depois de um envio que deu certo é inofensivo', async () => {
    const { gravador, chamadas } = emPrevia();

    gravador.send();
    await new Promise((r) => setImmediate(r));
    chamadas.length = 0;
    gravador.destroy();

    assert.equal(gravador.phase, 'idle');
    assert.deepEqual(chamadas, []);
});

test('o Enviar da pergunta reenvia a gravação e descarta a prévia', async () => {
    dialogAnswer = 'ok';
    const respostas = [false, true];
    const { gravador } = emPrevia({ wire: { confirmSendQuestion: 'Colega respondeu. Enviar?', sendVoice: async () => respostas.shift() } });

    gravador.send();
    await new Promise((r) => setImmediate(r));

    assert.deepEqual(respostas, []);
    assert.equal(gravador.phase, 'idle');
    assert.equal(gravador.blob, null);
});
