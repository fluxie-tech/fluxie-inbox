import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Foco do compositor: o campo vem do footer (que o assumir não troca) e a nota salva devolve o foco ao campo.
const factories = {};
let initHandler;

const originalDocument = globalThis.document;
const originalWindow = globalThis.window;

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; } };
globalThis.window = { localStorage: { getItem: () => null, setItem() {}, removeItem() {} }, Alpine: { data: (name, factory) => { factories[name] = factory; } } };

await import('../../resources/js/composer-mode.js');
initHandler();

after(() => {
    for (const [nome, original] of [['document', originalDocument], ['window', originalWindow]]) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const settle = () => new Promise((resolve) => setImmediate(resolve));

test('field() acha o textarea do footer mesmo com $root apontando para um bloco trocado', () => {
    const novo = { value: '' };
    const velho = { value: '' };
    const composer = factories.composerMode({}, 1, 2);

    composer.$el = { querySelector: () => novo };
    composer.$nextTick = () => {};
    composer.init();
    composer.$root = { querySelector: () => velho };

    assert.equal(composer.field(), novo);
});

const noteComposer = (saveNote) => {
    let focus = 0;
    const field = { value: 'nota', focus: () => focus++ };
    const composer = factories.composerMode({ saveNote, draft: '' }, 1, 2);

    composer.$el = { querySelector: () => field };
    composer.$root = composer.$el;
    composer.$nextTick = () => {};
    composer.$dispatch = () => {};
    composer.init();
    composer.$nextTick = (fn) => fn();
    composer.mode = 'note';

    return { composer, focused: () => focus };
};

test('nota salva devolve o foco ao campo', async () => {
    const { composer, focused } = noteComposer(() => Promise.resolve());

    composer.submit();
    await settle();

    assert.equal(focused(), 1);
});

test('nota recusada não move o foco', async () => {
    const { composer, focused } = noteComposer(() => Promise.reject(new Error('recusada')));

    composer.submit();
    await settle();

    assert.equal(focused(), 0);
});

const replyComposer = (results, wire = {}) => {
    const calls = [];
    const field = { value: 'oi', focus() {} };
    const $wire = { draft: '', attachments: [], ...wire, send: (...args) => { calls.push(args); return results.shift(); } };
    const composer = factories.composerMode($wire, 1, 2);

    composer.$el = { querySelector: () => field };
    composer.$root = composer.$el;
    composer.$dispatch = () => {};
    composer.$nextTick = () => {};
    composer.init();
    composer.$nextTick = (fn) => fn();
    globalThis.document.querySelector = () => null;

    return { composer, calls, field };
};

test('resposta que falhou e é reenviada com o mesmo texto leva o mesmo código', async () => {
    const { composer, calls, field } = replyComposer([Promise.reject(new Error('rede')), Promise.resolve()]);

    composer.submit();
    await settle();
    field.dispatchEvent = () => composer.onInput({ isTrusted: false, target: field });
    composer.set('oi'); // o texto devolvido ao campo depois da falha dispara input com o mesmo texto
    composer.submit();
    await settle();

    assert.equal(calls.length, 2);
    assert.match(calls[0][2], /^[A-Za-z0-9-]{1,64}$/);
    assert.equal(calls[1][2], calls[0][2]);
});

test('resposta enviada faz o próximo envio levar código novo', async () => {
    const { composer, calls } = replyComposer([Promise.resolve(), Promise.resolve()]);

    composer.submit();
    await settle();
    composer.submit();
    await settle();

    assert.notEqual(calls[1][2], calls[0][2]);
});

test('anexo mudado zera o código do envio', async () => {
    const { composer, calls } = replyComposer([Promise.reject(new Error('rede')), Promise.resolve()]);

    composer.submit();
    await settle();
    composer.attachmentsChanged();
    composer.submit();
    await settle();

    assert.notEqual(calls[1][2], calls[0][2]);
});

test('confirmar a pergunta reenvia com o mesmo código', async () => {
    const { composer, calls } = replyComposer([Promise.reject(new Error('rede')), Promise.resolve()]);

    composer.submit();
    await settle();
    composer.submit(true);
    await settle();

    assert.equal(calls[1][1], true);
    assert.ok(calls[0][2]);
    assert.equal(calls[1][2], calls[0][2]);
});

test('pergunta pendente mantém o código e o envio confirmado leva o mesmo', async () => {
    const { composer, calls } = replyComposer([Promise.resolve(), Promise.resolve()], { draft: 'oi', confirmSendQuestion: 'Enviar mesmo?', dismissSendQuestion() {} });

    globalThis.document.getElementById = () => null;
    composer.submit();
    await settle();
    composer.submit(true);
    await settle();

    assert.equal(calls[1][1], true);
    assert.ok(calls[0][2]);
    assert.equal(calls[1][2], calls[0][2]);
});

test('sem crypto.randomUUID (http fora de contexto seguro) o código sai mesmo assim', async () => {
    const original = Object.getOwnPropertyDescriptor(globalThis, 'crypto');
    const { composer, calls } = replyComposer([Promise.resolve()]);

    Object.defineProperty(globalThis, 'crypto', { value: {}, configurable: true });

    try {
        composer.submit();
        await settle();
    } finally {
        Object.defineProperty(globalThis, 'crypto', original);
    }

    assert.match(calls[0][2], /^[A-Za-z0-9-]{1,64}$/);
});

test('sendReply troca o código quando muda a citação e o mantém com a mesma', () => {
    const keys = [];
    const wire = { replyToId: 5, send: (_anchor, _confirmed, key) => keys.push(key) };
    const composer = factories.composerMode(wire, 1, 2);

    composer.sendReply('oi', false);
    composer.sendReply('oi', false);
    wire.replyToId = 9;
    composer.sendReply('oi', false);
    composer.sendReply('oi', false);

    assert.equal(keys[0], keys[1]);
    assert.notEqual(keys[1], keys[2]);
    assert.equal(keys[2], keys[3]);
});

let nextTicket = 100;

// Cada abertura é de um ticket novo: o foco automático do init vale só na primeira vez de cada ticket.
const openedComposer = ({ field, active, ticket = nextTicket++ }) => {
    const composer = factories.composerMode({ attachments: [] }, ticket, 2);

    globalThis.document.activeElement = active;
    composer.$el = { querySelector: () => field };
    composer.$nextTick = (fn) => fn();
    composer.init();

    return composer;
};

test('abrir a conversa com o foco no body foca o campo', () => {
    let focus = 0;

    openedComposer({ field: { value: '', focus: () => focus++, dispatchEvent() {} }, active: { tagName: 'BODY' } });

    assert.equal(focus, 1);
});

test('abrir a conversa não rouba o foco de outro campo', () => {
    let focus = 0;

    openedComposer({ field: { value: '', focus: () => focus++, dispatchEvent() {} }, active: { tagName: 'INPUT' } });

    assert.equal(focus, 0);
});

test('abrir a conversa sem campo não lança nem foca', () => {
    assert.doesNotThrow(() => openedComposer({ field: null, active: { tagName: 'BODY' } }));
});

test('abrir a conversa com o card da Fila (botão) focado foca o campo', () => {
    let focus = 0;

    openedComposer({ field: { value: '', focus: () => focus++, dispatchEvent() {} }, active: { tagName: 'BUTTON' } });

    assert.equal(focus, 1);
});

for (const [nome, active] of [['textarea', { tagName: 'TEXTAREA' }], ['select', { tagName: 'SELECT' }], ['contenteditable', { tagName: 'DIV', isContentEditable: true }]]) {
    test(`abrir a conversa não rouba o foco de ${nome}`, () => {
        let focus = 0;

        openedComposer({ field: { value: '', focus: () => focus++, dispatchEvent() {} }, active });

        assert.equal(focus, 0);
    });
}

test('recriar o footer do mesmo ticket (colega assume ou devolve) não foca o campo de novo', () => {
    let focus = 0;
    const open = (ticket) => openedComposer({ field: { value: '', focus: () => focus++, dispatchEvent() {} }, active: { tagName: 'BODY' }, ticket });

    open(1001);
    open(1002);
    open(1001);
    assert.equal(focus, 3, 'A, B e A de novo focam: trocou de ticket');

    open(1001);
    assert.equal(focus, 3, 'footer de A recriado sem trocar de ticket não foca');
});

test('fechar o ticket e abri-lo de novo foca; recriar o footer (destroy seguido de init na hora) não', () => {
    let focus = 0;
    const open = () => openedComposer({ field: { value: '', focus: () => focus++, dispatchEvent() {} }, active: { tagName: 'BODY' }, ticket: 2001 });
    const realNow = Date.now;
    let now = 1_000_000;

    Date.now = () => now;

    try {
        const first = open();
        assert.equal(focus, 1);

        first.destroy();
        now += 100; // recriação: o init do mesmo ticket vem logo depois do destroy
        open();
        assert.equal(focus, 1);

        now += 5000;
        const second = open(); // sem destroy: segue sem focar
        assert.equal(focus, 1);

        second.destroy();
        now += 5000; // fechou e voltou mais tarde
        open();
        assert.equal(focus, 2);
    } finally {
        Date.now = realNow;
    }
});

// Modo nota lembrado no sessionStorage: depois do reload o rascunho de nota não some da vista.
const withStorages = ({ session = {}, local = {}, sessionThrows = false } = {}, run) => {
    const before = [window.localStorage, window.sessionStorage];
    const bag = (data, throws = false) => ({
        getItem: (key) => { if (throws) throw new Error('bloqueado'); return data[key] ?? null; },
        setItem: (key, value) => { if (throws) throw new Error('bloqueado'); data[key] = String(value); },
        removeItem: (key) => { delete data[key]; },
    });

    window.localStorage = bag(local);
    window.sessionStorage = bag(session, sessionThrows);

    try {
        return run({ session, local });
    } finally {
        [window.localStorage, window.sessionStorage] = before;
    }
};

const reopen = (ticket) => {
    const dispatched = [];
    const field = { value: '', focus() {}, dispatchEvent() {} };
    const composer = factories.composerMode({ attachments: [] }, ticket, 7);

    composer.$el = { querySelector: () => field };
    composer.$nextTick = (fn) => fn();
    composer.$dispatch = (name, detail) => dispatched.push([name, detail]);
    globalThis.document.activeElement = { tagName: 'INPUT' };
    composer.init();

    return { composer, field, dispatched };
};

test('nota com rascunho volta no modo nota depois do reload', () => {
    withStorages({}, () => {
        const first = reopen(201);

        first.composer.toggle('note');
        first.field.value = 'oi nota';
        first.composer.save('note', 'oi nota');

        const { composer, field, dispatched } = reopen(201);

        assert.equal(composer.mode, 'note');
        assert.equal(field.value, 'oi nota');
        assert.deepEqual(dispatched, [['composer-mode', 'note']]);
    });
});

test('modo nota sem rascunho de nota abre em responder', () => {
    withStorages({ session: { 'composer-mode:7:202': 'note' } }, () => {
        assert.equal(reopen(202).composer.mode, 'reply');
    });
});

test('sem modo guardado abre em responder', () => {
    withStorages({ local: { 'rascunho:7:203:note': JSON.stringify({ text: 'x', at: Date.now() }) } }, () => {
        assert.equal(reopen(203).composer.mode, 'reply');
    });
});

test('valor estranho no sessionStorage abre em responder', () => {
    withStorages({ session: { 'composer-mode:7:204': 'banana' }, local: { 'rascunho:7:204:note': JSON.stringify({ text: 'x', at: Date.now() }) } }, () => {
        assert.equal(reopen(204).composer.mode, 'reply');
    });
});

test('sessionStorage bloqueado não quebra o init', () => {
    withStorages({ sessionThrows: true }, () => {
        const { composer } = reopen(205);

        assert.equal(composer.mode, 'reply');
        assert.doesNotThrow(() => composer.toggle('note'));
    });
});

test('com rascunho de resposta e de nota, o modo nota volta com o texto da nota e a troca preserva os dois', () => {
    const draft = (text) => JSON.stringify({ text, at: Date.now() });
    const local = { 'rascunho:7:206:reply': draft('texto resposta'), 'rascunho:7:206:note': draft('texto nota') };

    withStorages({ session: { 'composer-mode:7:206': 'note' }, local }, () => {
        const { composer, field } = reopen(206);

        assert.equal(composer.mode, 'note');
        assert.equal(field.value, 'texto nota');

        composer.toggle('reply');
        assert.equal(field.value, 'texto resposta');
        composer.toggle('note');
        assert.equal(field.value, 'texto nota');
        assert.equal(JSON.parse(local['rascunho:7:206:reply']).text, 'texto resposta');
        assert.equal(JSON.parse(local['rascunho:7:206:note']).text, 'texto nota');
    });
});
