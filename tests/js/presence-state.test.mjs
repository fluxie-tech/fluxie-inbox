import test from 'node:test';
import assert from 'node:assert/strict';
import {
    advance, createPresence, createTeamViewing, parseViewing, createCoalescer, createRequestGate, initialsBadge, typingLabel, reconnectDelay, authDelay, markOffline, createChannelRefs, createAuthHandler, createAuthBatcher, memberState, countMemberStates,
    VIEWING_TTL_MS, TYPING_TTL_MS, RECONNECT_JITTER_MS, REQUEST_MIN_MS,
} from '../../resources/js/presence-state.js';

const ana = { id: 2, name: 'Ana Lima', initials: 'AL' };
const bia = { id: 3, name: 'Bia Souza', initials: 'BS' };
const eu = { id: 1, name: 'Eu Mesmo', initials: 'EM' };

function setup() {
    const p = createPresence(1);
    p.members([eu, ana, bia]);
    return p;
}

test('known() é false antes de members()', () => {
    const p = createPresence(1);
    assert.equal(p.known(), false);
    p.members([]);
    assert.equal(p.known(), true);
});

test('o próprio usuário nunca aparece em viewers nem em typist', () => {
    const p = setup();
    p.viewing(1, 'a', 0);
    p.typing(1, true, false, 0);
    assert.deepEqual(p.viewers(1), []);
    assert.equal(p.typist(1), null);
});

test('viewing renovado a 44 s conta e a 45 s não', () => {
    const p = setup();
    p.viewing(2, 'a', 0);
    assert.deepEqual(p.viewers(VIEWING_TTL_MS - 1000), [ana]);
    assert.deepEqual(p.viewers(VIEWING_TTL_MS), []);
});

test('viewers vem ordenado por nome', () => {
    const p = setup();
    p.viewing(3, 'a', 0);
    p.viewing(2, 'a', 0);
    assert.deepEqual(p.viewers(1), [ana, bia]);
});

test('duas abas: left de uma mantém o usuário se a outra renovou', () => {
    const p = setup();
    p.viewing(2, 'a', 0);
    p.viewing(2, 'b', 0);
    p.left(2, 'a');
    assert.deepEqual(p.viewers(1), [ana]);
    p.left(2, 'b');
    assert.deepEqual(p.viewers(1), []);
});

test('leave apaga vendo e digitando na hora e o membro', () => {
    const p = setup();
    p.viewing(2, 'a', 0);
    p.typing(2, true, false, 0);
    p.leave(2);
    assert.deepEqual(p.viewers(1), []);
    assert.equal(p.typist(1), null);
});

test('join adiciona o membro', () => {
    const p = createPresence(1);
    p.members([]);
    p.join(ana);
    p.viewing(2, 'a', 0);
    assert.deepEqual(p.viewers(1), [ana]);
});

test('typing some após 8 s sem renovar e na hora com on=false', () => {
    const p = setup();
    p.typing(2, true, false, 0);
    assert.deepEqual(p.typist(TYPING_TTL_MS - 1), { name: 'Ana Lima', recording: false });
    assert.equal(p.typist(TYPING_TTL_MS), null);
    p.typing(2, true, true, 0);
    assert.equal(p.typist(1).recording, true);
    p.typing(2, false, false, 1);
    assert.equal(p.typist(2), null);
});

test('needsRequest: só entre 2 batimentos e o TTL, e só com colega', () => {
    const p = setup();
    p.viewing(2, 'a', 0);
    assert.equal(p.needsRequest(29000), false);
    assert.equal(p.needsRequest(31000), true);
    assert.equal(p.needsRequest(46000), false);
    const q = setup();
    q.viewing(1, 'a', 0);
    assert.equal(q.needsRequest(31000), false);
});

test('initialsBadge com 5 mostra 3 e extra 2', () => {
    const five = [1, 2, 3, 4, 5].map((id) => ({ id, name: `n${id}`, initials: `${id}` }));
    const { shown, extra } = initialsBadge(five);
    assert.equal(shown.length, 3);
    assert.equal(extra, 2);
    assert.deepEqual(initialsBadge(five.slice(0, 2)), { shown: five.slice(0, 2), extra: 0 });
});

test('typingLabel usa o primeiro nome', () => {
    assert.equal(typingLabel({ name: 'Maria Souza', recording: false }), 'Maria está digitando…');
    assert.equal(typingLabel({ name: 'Maria Souza', recording: true }), 'Maria está gravando áudio…');
    assert.equal(typingLabel(null), '');
});

test('reconnectDelay fica em [0, jitter]', () => {
    assert.equal(reconnectDelay(() => 0), 0);
    assert.equal(reconnectDelay(() => 0.999999), RECONNECT_JITTER_MS);
    assert.ok(Number.isInteger(reconnectDelay()));
});

test('ids em string (metadata.user_id) casam com ids numéricos', () => {
    const p = createPresence(5);
    p.members([{ id: '5', name: 'Eu', initials: 'E' }, { id: '7', name: 'Zé', initials: 'Z' }]);
    p.viewing('5', 'a', 0);
    p.typing('5', true, false, 0);
    p.viewing(7, 'a', 0);
    assert.deepEqual(p.viewers(1).map((m) => m.name), ['Zé']);
    assert.equal(p.typist(1), null);
    p.left('7', 'a');
    assert.deepEqual(p.viewers(1), []);
});

test('authDelay: carga normal não atrasa; reconexão atrasa de 0 a RECONNECT_JITTER_MS', () => {
    assert.equal(authDelay({ reconnecting: false, random: () => 0.9 }), 0);
    assert.equal(authDelay({ reconnecting: true, random: () => 0 }), 0);
    assert.equal(authDelay({ reconnecting: true, random: () => 0.5 }), RECONNECT_JITTER_MS / 2);
});

test('authDelay: só canais de presença esperam; private-inbox e private-users reautorizam na hora', () => {
    assert.equal(authDelay({ reconnecting: true, channelName: 'private-inbox', random: () => 0.5 }), 0);
    assert.equal(authDelay({ reconnecting: true, channelName: 'private-users.3', random: () => 0.5 }), 0);
    assert.equal(authDelay({ reconnecting: true, channelName: 'presence-ticket.9', random: () => 0.5 }), RECONNECT_JITTER_MS / 2);
});

test('markOffline: queda do websocket desassina a entrada e esquece a presença (desconhecida conta como colega)', () => {
    const entry = { subscribed: true, asked: 5, presence: createPresence(1) };
    entry.presence.members([{ id: 2, name: 'Ana' }]);
    entry.presence.viewing(2, 'a', 0);
    markOffline(entry, 1);
    assert.equal(entry.subscribed, false);
    assert.equal(entry.presence.known(), false);
    assert.deepEqual(entry.presence.viewers(0), []);
});

test('signature igual enquanto nada muda e diferente quando o "vendo" vence', () => {
    const p = setup();
    p.viewing(2, 'a', 0);
    assert.equal(p.signature(1000), p.signature(2000));
    assert.notEqual(p.signature(VIEWING_TTL_MS - 1000), p.signature(VIEWING_TTL_MS));
});

test('signature muda quando o "digitando" vence e de digitando para gravando', () => {
    const p = setup();
    p.typing(2, true, false, 0);
    const digitando = p.signature(1000);
    p.typing(2, true, true, 500);
    assert.notEqual(p.signature(1000), digitando);
    // O relógio só avança e a poda apaga: o instante anterior se lê primeiro.
    const antes = p.signature(TYPING_TTL_MS - 1000);
    assert.notEqual(p.signature(TYPING_TTL_MS + 500), antes);
});

test('signature muda quando o nome de quem vê muda no mesmo id', () => {
    const p = setup();
    p.viewing(2, 'a', 0);
    const antes = p.signature(1000);
    p.join({ id: 2, name: 'Ana Souza', initials: 'AS' });
    assert.notEqual(p.signature(1000), antes);
});

test('advance: sem mudança não muda, evento seguido de advance não muda de novo, vencimento do "vendo" muda', () => {
    const presence = setup();
    const entry = { presence, sig: presence.signature(0) };
    assert.equal(advance(entry, 1000), false);

    presence.viewing(2, 'a', 1000);
    assert.equal(advance(entry, 1000), true); // o evento (bump) grava a assinatura
    assert.equal(advance(entry, 2000), false); // o relógio não repete

    assert.equal(advance(entry, 1000 + VIEWING_TTL_MS), true);
});

test('advance: entry recém-criada com sig vazio muda no primeiro e não no segundo', () => {
    const entry = { presence: setup(), sig: '' };
    assert.equal(advance(entry, 0), true);
    assert.equal(advance(entry, 0), false);
});

test('advance: o vencimento do "digitando" muda', () => {
    const presence = setup();
    const entry = { presence, sig: presence.signature(0) };
    presence.typing(2, true, false, 0);
    assert.equal(advance(entry, 0), true);
    assert.equal(advance(entry, TYPING_TTL_MS - 1), false);
    assert.equal(advance(entry, TYPING_TTL_MS), true);
});

test('createTeamViewing: where devolve o ticket do aviso mais novo e some no TTL', () => {
    const t = createTeamViewing();
    t.viewing(2, 10, 'a', 0);
    t.viewing(2, 11, 'b', 5000);
    assert.equal(t.where(2, 6000), 11);
    assert.equal(t.where(2, 5000 + VIEWING_TTL_MS - 1), 11);
    assert.equal(t.where(2, 5000 + VIEWING_TTL_MS), null);
    assert.equal(t.where(9, 0), null);
});

test('createTeamViewing: left da única aba apaga, duas abas mantém, leave apaga tudo, id em texto casa com número', () => {
    const t = createTeamViewing();
    t.viewing('2', '10', 'a', 0);
    assert.equal(t.where(2, 1), 10);
    t.left(2, 10, 'a');
    assert.equal(t.where(2, 1), null);

    t.viewing(2, 10, 'a', 0);
    t.viewing(2, 10, 'b', 0);
    t.left(2, 10, 'a');
    assert.equal(t.where(2, 1), 10);
    t.leave('2');
    assert.equal(t.where(2, 1), null);

    t.viewing(3, 10, 'a', 0);
    t.clear();
    assert.equal(t.where(3, 1), null);
});

test('parseViewing: exige user_id, ticket inteiro positivo e aba em texto de até 64', () => {
    assert.deepEqual(parseViewing({ user_id: '2' }, { ticket: 5, tab: 'a' }), { userId: 2, ticket: 5, tab: 'a' });
    assert.equal(parseViewing(undefined, { ticket: 5, tab: 'a' }), null);
    assert.equal(parseViewing({}, { ticket: 5, tab: 'a' }), null);
    assert.equal(parseViewing({ user_id: 2 }, { ticket: '5', tab: 'a' }), null);
    assert.equal(parseViewing({ user_id: 2 }, { ticket: 0, tab: 'a' }), null);
    assert.equal(parseViewing({ user_id: 2 }, { ticket: 1.5, tab: 'a' }), null);
    assert.equal(parseViewing({ user_id: 2 }, { ticket: 5, tab: 7 }), null);
    assert.equal(parseViewing({ user_id: 2 }, { ticket: 5, tab: 'x'.repeat(65) }), null);
    assert.equal(parseViewing({ user_id: 2 }, null), null);
});

test('createTeamViewing: no máximo 10 abas por usuário, a mais velha sai', () => {
    const t = createTeamViewing();
    for (let i = 0; i < 11; i++) t.viewing(2, 100 + i, `t${i}`, i);
    assert.equal(t.where(2, 11), 110);
    t.left(2, 100, 't0');
    assert.equal(t.size(2), 10);
});

test('createTeamViewing: where só considera as conversas aceitas pelo filtro', () => {
    const t = createTeamViewing();
    t.viewing(2, 10, 'a', 0);
    t.viewing(2, 99, 'b', 5000);
    assert.equal(t.where(2, 6000), 99);
    assert.equal(t.where(2, 6000, (id) => id === 10), 10);
    assert.equal(t.where(2, 6000, () => false), null);
});

test('createCoalescer: vários avisos dentro da janela viram uma chamada só', () => {
    const calls = [];
    let pending = null;
    const c = createCoalescer(() => calls.push(1), 1500, (fn, ms) => { pending = { fn, ms }; return pending; }, () => { pending = null; });
    c.call(); c.call(); c.call();
    assert.equal(pending.ms, 1500);
    assert.equal(calls.length, 0);
    pending.fn();
    assert.equal(calls.length, 1);
    c.call();
    assert.ok(pending);
    c.cancel();
    assert.equal(pending, null);
});

test('o freio responde ao pedido no máximo uma vez por REQUEST_MIN_MS', () => {
    const gate = createRequestGate();

    assert.equal(gate.allow(1000), true);
    assert.equal(gate.allow(1000 + REQUEST_MIN_MS - 1), false);
    assert.equal(gate.allow(1000 + REQUEST_MIN_MS), true);
    assert.equal(gate.allow(1000 + REQUEST_MIN_MS + 1), false);
});

function channelRefs() {
    const left = [];
    const queue = [];
    const refs = createChannelRefs((name) => left.push(name), (fn) => queue.push(fn));

    return { refs, left, run: () => queue.splice(0).forEach((fn) => fn()) };
}

test('createChannelRefs solta o canal quando a última conversa sai', () => {
    const { refs, left, run } = channelRefs();

    refs.hold(5);
    refs.release(5);
    run();

    assert.deepEqual(left, ['private-ticket.5']);
});

test('A → B → A no mesmo tique não solta A', () => {
    const { refs, left, run } = channelRefs();

    refs.hold(5);
    refs.release(5);
    refs.hold(5);
    run();

    assert.deepEqual(left, []);
});

test('release sem hold não faz nada', () => {
    const { refs, left, run } = channelRefs();

    refs.release(9);
    run();

    assert.deepEqual(left, []);
    assert.equal(refs.count(9), 0);
});

test('duas partes no mesmo ticket: soltar uma não solta o canal', () => {
    const { refs, left, run } = channelRefs();

    refs.hold(5);
    refs.hold(5);
    refs.release(5);
    run();

    assert.deepEqual(left, []);
});

test('needsRequest ignora quem não é membro', () => {
    const p = setup();
    p.viewing(99, 'a', 0);
    assert.equal(p.needsRequest(31000), false);
});

test('needsRequest nas bordas', () => {
    const p = setup();
    p.viewing(2, 'a', 0);
    assert.equal(p.needsRequest(30000), false);
    assert.equal(p.needsRequest(30001), true);
    assert.equal(p.needsRequest(44999), true);
    assert.equal(p.needsRequest(45000), false);
});

test('typingLabel com nome vazio ou com espaço na frente', () => {
    assert.equal(typingLabel({ name: '', recording: false }), 'Alguém está digitando…');
    assert.equal(typingLabel({ name: '  Ana Lima', recording: false }), 'Ana está digitando…');
});

test('signature poda o que venceu', () => {
    const p = setup();
    p.viewing(2, 'a', 0);
    p.typing(3, true, false, 0);
    assert.notEqual(p.signature(1000), '|');
    assert.equal(p.signature(46000), '|');
    assert.deepEqual(p.viewers(46000), []);
    assert.equal(p.needsRequest(46000), false);
    p.viewing(2, 'a', 46000);
    assert.deepEqual(p.viewers(47000).map((v) => v.id), [2]);
});

test('createAuthHandler usa o socket da hora do envio', async () => {
    let fire;
    const sent = [];
    const handler = createAuthHandler({
        request: async (socketId, channelName) => { sent.push([socketId, channelName]); return { ok: true, json: async () => ({ auth: 'x' }) }; },
        currentSocketId: () => 'novo',
        delayFor: () => 5,
        schedule: (fn) => { fire = fn; },
    });
    const done = new Promise((resolve) => handler({ socketId: 'velho', channelName: 'presence-ticket.1' }, (e, d) => resolve([e, d])));

    fire();
    assert.deepEqual(await done, [null, { auth: 'x' }]);
    assert.deepEqual(sent, [['novo', 'presence-ticket.1']]);
});

test('createAuthHandler leva o status do erro', async () => {
    const handler = createAuthHandler({
        request: async () => ({ ok: false, status: 403 }),
        currentSocketId: () => undefined,
        delayFor: () => 0,
        schedule: (fn) => fn(),
    });
    const [error, data] = await new Promise((resolve) => handler({ socketId: 's', channelName: 'c' }, (e, d) => resolve([e, d])));

    assert.equal(error.status, 403);
    assert.equal(error.message, 'HTTP 403');
    assert.equal(data, null);
});

test('memberState: fora do canal é offline; no canal, ausente só se está sem uso', () => {
    assert.equal(memberState(false, false), 'offline');
    assert.equal(memberState(false, true), 'offline');
    assert.equal(memberState(true, false), 'online');
    assert.equal(memberState(true, true), 'away');
});

test('countMemberStates: conta online e ausentes só entre as pessoas da lista, nunca quem está fora dela', () => {
    const count = countMemberStates([1, 2, 3, 4], [2, 3, 99], [3, 99]);

    assert.deepEqual(count, { online: 1, away: 1 });
});

const lote = (send) => {
    const timers = [];
    const request = createAuthBatcher(send, 20, (fn) => timers.push(fn));

    return { request, vence: () => timers.splice(0).forEach((fn) => fn()) };
};

test('createAuthBatcher junta os canais do mesmo socket num envio e devolve a cada um a sua resposta', async () => {
    const envios = [];
    const { request, vence } = lote(async (socketId, channels) => {
        envios.push([socketId, [...channels]]);
        return { ok: true, status: 200, json: async () => ({ 'private-inbox': { auth: 'a' }, 'private-ticket.9': null }) };
    });
    const pedidos = [request('s1', 'private-inbox'), request('s1', 'private-ticket.9')];

    vence();
    const [aceito, negado] = await Promise.all(pedidos);

    assert.deepEqual(envios, [['s1', ['private-inbox', 'private-ticket.9']]]);
    assert.deepEqual([aceito.ok, await aceito.json()], [true, { auth: 'a' }]);
    assert.deepEqual([negado.ok, negado.status], [false, 403]);
});

test('createAuthBatcher separa por socket, por teto de canais e por janela', async () => {
    const envios = [];
    const { request, vence } = lote(async (socketId, channels) => { envios.push([socketId, channels.length]); return { ok: true, status: 200, json: async () => ({}) }; });
    const pedidos = [request('s1', 'c'), request('s2', 'c')];

    for (let i = 0; i < 21; i++) pedidos.push(request('s3', `c${i}`));
    vence();
    await Promise.all(pedidos);
    const depois = request('s3', 'd');
    vence();
    await depois;

    assert.deepEqual(envios, [['s1', 1], ['s2', 1], ['s3', 20], ['s3', 1], ['s3', 1]]);
});

test('createAuthBatcher: a falha do lote chega a todos os canais, nenhum fica esperando', async () => {
    const erro = lote(async () => ({ ok: false, status: 500 }));
    const respostas = [erro.request('s', 'a'), erro.request('s', 'b')];
    erro.vence();
    assert.deepEqual((await Promise.all(respostas)).map((r) => [r.ok, r.status]), [[false, 500], [false, 500]]);

    for (const send of [async () => { throw new Error('sem rede'); }, async () => ({ ok: true, status: 200, json: async () => { throw new SyntaxError('html'); } })]) {
        const { request, vence } = lote(send);
        const pedidos = [request('s', 'a'), request('s', 'b')];
        vence();
        assert.deepEqual((await Promise.allSettled(pedidos)).map((r) => r.status), ['rejected', 'rejected']);
    }
});
