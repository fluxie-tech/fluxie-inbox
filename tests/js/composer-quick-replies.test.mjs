import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Respostas rápidas do compositor: a lista vem do servidor uma vez e o `/` e o botão filtram no navegador.
const factories = {};
let initHandler;

const originalDocument = globalThis.document;
const originalWindow = globalThis.window;
const stored = [];

const handlers = {};
const reconnect = {};

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; }, querySelector: (selector) => (selector === 'meta[name="alert-user"]' ? { content: '7' } : null) };
globalThis.window = { Echo: { private: () => ({ listen(name, handler) { handlers[name] = handler; return this; } }) }, Livewire: { on: (name, handler) => { reconnect[name] = handler; } }, localStorage: { getItem: () => null, setItem: (key, value) => stored.push([key, value]), removeItem() {} }, Alpine: { data: (name, factory) => { factories[name] = factory; } } };

await import('../../resources/js/composer-mode.js');

after(() => {
    for (const [nome, original] of [['document', originalDocument], ['window', originalWindow]]) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const settle = () => new Promise((resolve) => setImmediate(resolve));

const replies = [
    { id: 1, shortcut: 'horario', body: 'Atendemos das 8h às 18h.' },
    { id: 2, shortcut: 'prazo', body: 'O prazo é de 3 dias.' },
    { id: 3, shortcut: 'preco', body: 'Consulte a tabela.' },
];

const open = ({ list = () => Promise.resolve(replies), value = '', wire = {} } = {}) => {
    initHandler(); // o cache é um por `alpine:init`: cada teste começa com o seu

    const calls = { list: 0, send: 0 };
    const field = {
        value,
        selectionStart: value.length,
        selectionEnd: value.length,
        tagName: 'TEXTAREA',
        setSelectionRange(a, b) { this.selectionStart = a; this.selectionEnd = b; },
        focus() {},
        dispatchEvent() {},
    };
    const $wire = {
        draft: '',
        attachments: [],
        quickReplyList: () => { calls.list++; return list(); },
        send: () => { calls.send++; return Promise.resolve(); },
        ...wire,
    };
    const composer = factories.composerMode($wire, 1, 2);

    composer.$el = { querySelector: () => field };
    composer.$dispatch = () => {};
    composer.$nextTick = () => {};
    composer.init();
    composer.$nextTick = (fn) => fn();
    globalThis.document.activeElement = field; // quem digita está com o foco no campo

    return { composer, field, calls };
};

const type = (composer, field, value, isTrusted = true) => {
    field.value = value;
    field.selectionStart = field.selectionEnd = value.length;
    composer.onInput({ isTrusted, target: field });
};

test('digitar /pr abre a lista com a primeira destacada e busca no servidor uma vez', async () => {
    const { composer, field, calls } = open();

    type(composer, field, '/p');
    type(composer, field, '/pr');
    await settle();

    assert.equal(calls.list, 1);
    assert.equal(composer.quickOpen, true);
    assert.equal(composer.quickActive, 0);
    assert.equal(composer.quickActiveId, 'quick-reply-2');
    assert.notEqual(composer.quickStatus, '');

    const other = open();

    type(other.composer, other.field, '/pr', false);
    await settle();

    assert.equal(other.calls.list, 0);
    assert.equal(other.composer.quickOpen, false);
});

test('Enter com a lista aberta põe o texto no campo e não envia; o próximo Enter envia', async () => {
    const { composer, field, calls } = open();
    let prevented = 0;
    const enter = () => composer.enter({ preventDefault: () => prevented++, shiftKey: false }, 0);

    type(composer, field, '/pr');
    await settle();
    enter();

    assert.equal(prevented, 1);
    assert.equal(field.value, 'O prazo é de 3 dias.');
    assert.equal(composer.quickOpen, false);
    assert.ok(stored.some(([, v]) => v.includes('O prazo é de 3 dias.')), 'rascunho gravado');
    assert.equal(calls.send, 0);

    enter();
    await settle();

    assert.equal(calls.send, 1);
});

test('setas mudam a destacada e dão a volta; fechada, a tecla segue', async () => {
    const { composer, field } = open();
    let prevented = 0;
    const key = (name) => composer.mentionKey({ key: name, preventDefault: () => prevented++ });

    key('ArrowDown');
    assert.equal(prevented, 0);

    type(composer, field, '/');
    await settle();
    key('ArrowDown');
    assert.equal(composer.quickActive, 1);
    assert.equal(composer.quickActiveId, 'quick-reply-2');
    key('ArrowUp');
    key('ArrowUp');
    assert.equal(composer.quickActive, 2);
    assert.equal(prevented, 3);
});

test('Esc fecha a lista do / e só consome com ela aberta', async () => {
    const { composer, field } = open();
    let prevented = 0;
    const event = { preventDefault: () => prevented++ };

    composer.closeQuickList(event);
    assert.equal(prevented, 0);

    type(composer, field, '/pr');
    await settle();
    composer.closeQuickList(event);

    assert.equal(prevented, 1);
    assert.equal(composer.quickOpen, false);
    assert.equal(composer.quickStatus, '');
    assert.equal(field.value, '/pr'); // o Esc fecha a lista e não mexe no que foi digitado
});

test('Esc com o popover do botão aberto o fecha, devolve o foco ao campo e consome a tecla; fechado, a tecla segue', async () => {
    const { composer } = open();
    const dispatched = [];
    let prevented = 0;
    const event = { preventDefault: () => prevented++ };

    composer.$dispatch = (name) => dispatched.push(name);

    composer.closeQuickReplies(event);
    assert.equal(prevented, 0);
    assert.deepEqual(dispatched, []);

    composer.toggleQuickMenu();
    await settle();
    composer.closeQuickReplies(event);

    assert.equal(prevented, 1);
    assert.equal(composer.quickMenuOpen, false);
    assert.deepEqual(dispatched, ['composer-focus']);
});

test('botão busca uma vez e insere no cursor', async () => {
    const { composer, field, calls } = open({ value: 'oi ', wire: { set() { throw new Error('sem $wire.set'); } } });

    assert.deepEqual(composer.quickList, []);
    assert.equal(composer.quickEmpty, false);

    composer.toggleQuickMenu();
    await settle();
    assert.equal(composer.quickMenuOpen, true);
    assert.equal(calls.list, 1);
    assert.equal(composer.quickList.length, 3);

    composer.toggleQuickMenu();
    composer.toggleQuickMenu();
    await settle();
    assert.equal(composer.quickList.length, 3);
    assert.equal(calls.list, 1);

    composer.insertQuickReply('X');
    assert.equal(field.value, 'oi X');
    assert.equal(composer.quickMenuOpen, false);

    const empty = open({ list: () => Promise.resolve([]) });

    empty.composer.toggleQuickMenu();
    await settle();
    assert.equal(empty.composer.quickEmpty, true);
});

test('falha ao buscar não abre nada e o Enter segue para o servidor', async () => {
    const { composer, field, calls } = open({ list: () => Promise.reject(new Error('rede')) });

    type(composer, field, '/pr');
    await settle();
    assert.equal(composer.quickOpen, false);

    composer.toggleQuickMenu();
    await settle();
    assert.equal(composer.quickMenuOpen, false);

    composer.enter({ preventDefault() {}, shiftKey: false }, 0);
    await settle();
    assert.equal(calls.send, 1);
});

test('lista que chega com o envio em curso não reabre', async () => {
    let resolve;
    const { composer, field } = open({ list: () => new Promise((r) => { resolve = r; }) });

    type(composer, field, '/ok');
    composer.enter({ preventDefault() {}, shiftKey: false }, 0);
    resolve(replies);
    await settle();

    assert.equal(composer.quickOpen, false);
});

test('uma só resposta que casa é anunciada no singular', async () => {
    const { composer, field } = open();

    type(composer, field, '/pra');
    await settle();

    assert.match(composer.quickStatus, /^1 resposta\. /);
});

test('campo que perdeu o foco enquanto a lista carregava não abre a lista', async () => {
    let resolve;
    const { composer, field } = open({ list: () => new Promise((r) => { resolve = r; }) });

    type(composer, field, '/pr');
    globalThis.document.activeElement = { tagName: 'BODY' };
    resolve(replies);
    await settle();

    assert.equal(composer.quickOpen, false);
});

test('reabrir a lista não busca de novo', async () => {
    const { composer, field, calls } = open();

    type(composer, field, '/p');
    type(composer, field, '/pr');
    await settle();
    assert.equal(calls.list, 1);

    type(composer, field, 'oi');
    type(composer, field, '/p');
    await settle();
    assert.equal(calls.list, 1);
});

test('a lista antiga fica até a nova chegar e resposta atrasada não sobrescreve a mais nova', async () => {
    const resolvers = [];
    const { composer, field } = open({ list: () => new Promise((r) => resolvers.push(r)) });
    const fresh = [{ id: 9, shortcut: 'novo', body: 'Novo.' }];

    type(composer, field, '/p');
    resolvers[0](replies);
    await settle();
    handlers['.quick-replies.changed']();
    type(composer, field, 'oi');
    type(composer, field, '/n');
    assert.equal(composer.quickReplies.length, 3);

    handlers['.quick-replies.changed']();
    type(composer, field, 'oi');
    type(composer, field, '/n');
    resolvers[2](fresh);
    await settle();
    resolvers[1](replies);
    await settle();

    assert.deepEqual(composer.quickReplies, fresh);
    assert.equal(composer.quickOpen, true);
});

test('escolher a resposta e digitar / de novo não busca de novo', async () => {
    const { composer, field, calls } = open();

    type(composer, field, '/pr');
    await settle();
    composer.pickQuickReply(composer.quickItems[0]);
    field.value = '';
    type(composer, field, '/', false);
    type(composer, field, '/');
    await settle();

    assert.equal(calls.list, 1);
});

test('falha na busca depois do evento não apaga a lista anterior', async () => {
    const calls = [];
    const { composer, field } = open({ list: () => new Promise((resolve, reject) => calls.push({ resolve, reject })) });

    type(composer, field, '/p');
    calls[0].resolve(replies);
    await settle();
    handlers['.quick-replies.changed']();
    type(composer, field, 'oi');
    type(composer, field, '/p');
    calls[1].reject(new Error('rede'));
    await settle();

    assert.equal(composer.quickReplies.length, 3);
    assert.equal(composer.quickOpen, false);
});

test('quick-replies.changed faz a próxima abertura buscar', async () => {
    const { composer, calls } = open();

    composer.toggleQuickMenu();
    await settle();
    composer.toggleQuickMenu();
    handlers['.quick-replies.changed']();
    composer.toggleQuickMenu();
    await settle();

    assert.equal(calls.list, 2);
});

test('reconexão do tempo real também invalida a lista', async () => {
    const { composer, calls } = open();

    composer.toggleQuickMenu();
    await settle();
    reconnect['realtime-reconnected']();
    composer.toggleQuickMenu();
    composer.toggleQuickMenu();
    await settle();

    assert.equal(calls.list, 2);
});
