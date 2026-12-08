import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Arnês do gravador: captura a fábrica do Alpine com `document`/`window` falsos e monta o objeto com um `$wire` falso.
// Um diálogo falso responde ao `askConfirm` com `dialogAnswer` ('ok' confirma, 'cancel' recusa).
const factories = {};
const handlers = {};
let dialogAnswer = 'cancel';

const originals = Object.fromEntries(['document', 'window', 'navigator', 'File', 'URL', 'MediaRecorder'].map((n) => [n, globalThis[n]]));

const dialog = {
    returnValue: '',
    addEventListener(event, handler) { this.onClose = handler; },
    showModal() { this.returnValue = dialogAnswer; this.onClose(); },
    querySelector: () => ({ textContent: '', hidden: false, focus() {} }),
    querySelectorAll: () => [],
};

globalThis.document = {
    addEventListener: (event, handler) => { handlers[event] = handler; },
    querySelector: () => null,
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

    return { gravador, chamadas, $wire };
}

function emPrevia(opcoes) {
    globalThis.File = class { constructor(parts, name, init) { this.name = name; this.type = init?.type; } };
    globalThis.URL = { createObjectURL: () => 'blob:x', revokeObjectURL() {} };
    const { gravador, chamadas, $wire } = novo(opcoes);
    gravador.blob = { size: 1 };
    gravador.url = 'blob:x';
    gravador.phase = 'preview';
    gravador.voiceKey = 'chave-1';

    return { gravador, chamadas, $wire };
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

// Pedido de microfone que o teste resolve à mão; conta os pedidos e as gravações criadas.
function microfoneManual() {
    const pendentes = [];
    const pedidos = { total: 0, gravacoes: 0 };
    const faixas = [];
    Object.defineProperty(globalThis, 'navigator', {
        value: { mediaDevices: { getUserMedia: () => { pedidos.total++; return new Promise((r) => pendentes.push(r)); } } },
        configurable: true,
    });
    globalThis.MediaRecorder = class {
        static isTypeSupported() { return true; }
        constructor() { pedidos.gravacoes++; this.state = 'inactive'; }
        start() {}
        stop() {}
    };
    const stream = { getTracks: () => [{ stop() { faixas.push('stop'); } }] };
    // Intervalos órfãos seguram o processo: o `limpar` os derruba mesmo quando o código sob teste deixa algum vivo.
    const intervalos = [];
    const intervaloReal = globalThis.setInterval;
    globalThis.setInterval = (...args) => { const h = intervaloReal(...args); intervalos.push(h); return h; };

    return {
        pedidos,
        faixas,
        resolver: () => pendentes.forEach((r) => r(stream)),
        limpar: () => { globalThis.setInterval = intervaloReal; intervalos.forEach((h) => clearInterval(h)); },
    };
}

test('dois cliques no microfone abrem um só stream', async () => {
    const microfone = microfoneManual();
    const { gravador } = novo();

    try {
        const primeiro = gravador.start();
        const segundo = gravador.start();
        microfone.resolver();
        await Promise.all([primeiro, segundo]);

        assert.equal(microfone.pedidos.total, 1);
        assert.equal(microfone.pedidos.gravacoes, 1);
    } finally {
        microfone.limpar();
        gravador.destroy();
    }
});

test('destruído durante o pedido de permissão não grava nem avisa', async () => {
    const microfone = microfoneManual();
    const { gravador, chamadas } = novo();

    try {
        const iniciando = gravador.start();
        gravador.destroy();
        microfone.resolver();
        await iniciando;

        assert.deepEqual(microfone.faixas, ['stop']);
        assert.equal(microfone.pedidos.gravacoes, 0);
        assert.equal(chamadas.some((c) => Array.isArray(c) && c[1] === true), false);
        assert.equal(gravador.timer, null);
        assert.equal(gravador.beat, null);
    } finally {
        microfone.limpar();
        gravador.destroy();
    }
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

test('o Tente de novo repete o código da gravação; regravar e descartar o trocam', async () => {
    const codigos = [];
    let falhar = true;
    const { gravador } = emPrevia({ wire: { sendVoice: async (...args) => { codigos.push(args[3]); if (falhar) { falhar = false; throw new Error('rede'); } return true; } } });
    gravador.voiceKey = 'k-1';

    gravador.send();
    await new Promise((r) => setImmediate(r));
    gravador.send();
    await new Promise((r) => setImmediate(r));

    assert.deepEqual(codigos, ['k-1', 'k-1']);

    gravador.voiceKey = 'k-1';
    gravador.discard();
    assert.equal(gravador.voiceKey, null);
});

test('a prévia nova nasce com código novo', async () => {
    const { gravador } = emPrevia();
    gravador.seconds = 3;
    gravador.phase = 'recording';
    gravador.mime = 'audio/ogg';
    const cabecalho = new Uint8Array(38);
    cabecalho.set([0x4f, 0x67, 0x67, 0x53]);
    cabecalho.set([...'OpusHead'].map((c) => c.charCodeAt(0)), 28);
    cabecalho[37] = 1;
    gravador.chunks = [cabecalho];
    const antes = gravador.voiceKey;

    await gravador.finish();

    assert.match(gravador.voiceKey ?? '', /^[A-Za-z0-9-]{1,64}$/);
    assert.notEqual(gravador.voiceKey, antes);
});

test('envio anterior ainda não terminou: a prévia e o código ficam e o próximo envio repete o código', async () => {
    const codigos = [];
    const { gravador } = emPrevia({ wire: { sendVoice: async (...args) => { codigos.push(args[3]); return false; } } });
    gravador.voiceKey = 'k-9';

    gravador.send();
    await new Promise((r) => setImmediate(r));

    assert.equal(gravador.phase, 'preview');
    assert.equal(gravador.voiceKey, 'k-9');

    gravador.send();
    await new Promise((r) => setImmediate(r));

    assert.deepEqual(codigos, ['k-9', 'k-9']);
});

test('offline solta o envio preso, avisa e mantém a prévia e a chave', () => {
    let cancelado = null;
    const cancelados = [];
    const { gravador, $wire } = emPrevia({ wire: { $upload: (n, f, ok, erro, prog, cancel) => { cancelado = cancel; } } });
    $wire.$cancelUpload = (nome) => { cancelados.push(nome); cancelado(); };
    Object.defineProperty(globalThis, 'navigator', { value: { onLine: true }, configurable: true });

    gravador.send();
    assert.equal(gravador.sending, true);
    gravador.dropUploads();

    assert.equal(gravador.sending, false);
    assert.equal(gravador.error, 'Não foi possível enviar o áudio. Tente de novo.');
    assert.equal(gravador.phase, 'preview');
    assert.deepEqual(cancelados, ['voice']);
    assert.equal(gravador.voiceKey, 'chave-1');
});

test('sem rede o envio do áudio avisa sem chamar o upload', () => {
    let subiu = false;
    const { gravador } = emPrevia({ wire: { $upload: () => { subiu = true; } } });
    Object.defineProperty(globalThis, 'navigator', { value: { onLine: false }, configurable: true });

    gravador.send();

    assert.equal(subiu, false);
    assert.equal(gravador.sending, false);
    assert.equal(gravador.error, 'Não foi possível enviar o áudio. Tente de novo.');
});
