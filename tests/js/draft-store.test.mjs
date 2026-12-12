import assert from 'node:assert/strict';
import test from 'node:test';
import { anchorFor, draftAfterSend, newSendKey, nextSendKey, draftTicketId, draftTicketIds, parseDraft, staleDraftKeys, visibleMax } from '../../resources/js/draft-store.js';

const DAY = 86_400_000;
const WEEK = 7 * DAY;
const NOW = 10 * WEEK;

test('parseDraft lê o formato antigo (texto cru) e o novo (JSON com data)', () => {
    assert.deepEqual(parseDraft('oi'), { text: 'oi', at: null });
    assert.deepEqual(parseDraft('{"text":"oi","at":1}'), { text: 'oi', at: 1 });
    assert.deepEqual(parseDraft('{quebrado'), { text: '{quebrado', at: null });
    assert.deepEqual(parseDraft(null), { text: '', at: null });
});

test('staleDraftKeys devolve só as chaves do usuário vencidas; sem data não vence', () => {
    const old = JSON.stringify({ text: 'a', at: NOW - WEEK - 1 });
    const fresh = JSON.stringify({ text: 'b', at: NOW - DAY });
    const entries = [
        ['rascunho:1:10:reply', old],
        ['rascunho:1:11:reply', fresh],
        ['rascunho:1:12:note', 'texto antigo sem data'],
        ['rascunho:2:13:reply', old],
        ['outra-chave', old],
    ];
    assert.deepEqual(staleDraftKeys(entries, 1, NOW, WEEK), ['rascunho:1:10:reply']);
});

test('draftTicketId lê o id da chave do usuário, ou null', () => {
    assert.equal(draftTicketId('rascunho:1:10:reply', 1), 10);
    assert.equal(draftTicketId('rascunho:2:10:reply', 1), null);
    assert.equal(draftTicketId('rascunho:1:x:reply', 1), null);
});

test('draftTicketIds ordena do mais antigo e põe o formato antigo primeiro', () => {
    const at = (n) => JSON.stringify({ text: 'a', at: n });
    const entries = [
        ['rascunho:1:30:reply', at(300)],
        ['rascunho:1:10:reply', at(100)],
        ['rascunho:1:20:reply', 'texto cru'],
        ['rascunho:1:10:note', at(500)],
        ['rascunho:2:40:reply', at(50)],
    ];
    assert.deepEqual(draftTicketIds(entries, 1), [20, 10, 30]);
});

test('draftTicketIds mantém a ordem de entrada quando duas datas empatam', () => {
    const at = JSON.stringify({ text: 'a', at: 100 });
    const entries = [
        ['rascunho:1:30:reply', at],
        ['rascunho:1:10:reply', at],
        ['rascunho:1:20:reply', at],
    ];
    assert.deepEqual(draftTicketIds(entries, 1), [30, 10, 20]);
});

test('draftAfterSend: enviou, some; validação recusou, fica o que o servidor devolveu; falha de rede devolve o texto guardado; cancelada pelo reload por versão não devolve nada', () => {
    assert.equal(draftAfterSend('oi', '', false), '');
    assert.equal(draftAfterSend('oi', 'oi editado', false), 'oi editado');
    assert.equal(draftAfterSend('oi', '', true), 'oi');
    assert.equal(draftAfterSend('oi', '', true, true), '');
});

test('anchorFor: começar, restaurar rascunho e trocar de conversa ancoram no maior id visível', () => {
    for (const event of ['start', 'restore', 'switch']) {
        assert.equal(anchorFor({ anchor: 5, visibleMax: 9, event }), 9);
        assert.equal(anchorFor({ anchor: null, visibleMax: 9, event }), 9);
    }
});

test('anchorFor: continuar digitando mantém a âncora; sem âncora usa o maior id visível', () => {
    assert.equal(anchorFor({ anchor: 5, visibleMax: 9, event: 'typing' }), 5);
    assert.equal(anchorFor({ anchor: null, visibleMax: 9, event: 'typing' }), 9);
});

test('anchorFor: conversa sem mensagem visível fica sem âncora', () => {
    assert.equal(anchorFor({ anchor: null, visibleMax: null, event: 'start' }), null);
});

test('visibleMax lê o maior id de mensagem da conversa na tela; vazio ou ausente vira null', () => {
    const page = (value) => ({ querySelector: () => (value === undefined ? null : { dataset: { newestMessageId: value } }) });

    assert.equal(visibleMax(page('42')), 42);
    assert.equal(visibleMax(page('')), null);
    assert.equal(visibleMax(page(undefined)), null);
});

test('anchorFor: trocar de Nota para Responder usa typing e mantém a âncora; só a troca de conversa reancora', () => {
    assert.equal(anchorFor({ anchor: 5, visibleMax: 9, event: 'typing' }), 5);
    assert.equal(anchorFor({ anchor: 5, visibleMax: 9, event: 'restore' }), 9);
});

test('nextSendKey cria código na primeira vez, repete com o mesmo texto e troca com outro', () => {
    let n = 0;
    const make = () => `k${++n}`;
    const first = nextSendKey(null, 'oi', make);

    assert.deepEqual(first, { key: 'k1', text: 'oi' });
    assert.equal(nextSendKey(first, 'oi', make), first);
    assert.deepEqual(nextSendKey(first, 'oi!', make), { key: 'k2', text: 'oi!' });
});

test('newSendKey gera códigos que o servidor aceita e que não se repetem', () => {
    assert.match(newSendKey(), /^[A-Za-z0-9-]{1,64}$/);
    assert.notEqual(newSendKey(), newSendKey());
});
