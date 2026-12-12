import assert from 'node:assert/strict';
import test from 'node:test';
import { whatsappText, mutedLabel, returnFocusTarget, closedKey, RETURN_REFRESH_MS, shouldRefreshOnReturn, GRAVE_REPEAT_MS, CRITICAL_REPEAT_MS, MAX_REPEATS, audioStripHidden, isMuted, openAudio, repeatMs, soundFor, wantsBalloon, balloonPermission, balloonOn } from '../../resources/js/alerts-rules.js';

const base = () => ({
    sound: { message: true, queue: true, assigned: true, sla: true },
    volume: 70,
    repeat: true,
    desktop_notifications: false,
    mute_critical_until: null,
});
const NOW = Date.parse('2026-10-30T12:00:00Z');

test('mensagem toca, mas não para a conversa aberta e em foco', () => {
    assert.equal(soundFor('message', base(), { ticketId: 5, openTicketId: 7, focused: true }), 'comum');
    assert.equal(soundFor('message', base(), { ticketId: 5, openTicketId: 5, focused: true }), null);
    assert.equal(soundFor('message', base(), { ticketId: 5, openTicketId: 5, focused: false }), 'comum');
});

test('cada tipo respeita o seu interruptor', () => {
    const s = base();
    s.sound.queue = false;
    s.sound.sla = false;
    assert.equal(soundFor('queue', s), null);
    assert.equal(soundFor('assigned', s), 'comum');
    assert.equal(soundFor('mention', s), 'comum');
    assert.equal(soundFor('sla_warn', s), null);
    assert.equal(soundFor('sla_breached', s), null);
});

test('o crítico toca com o som crítico e o silêncio por tempo o cala', () => {
    const s = base();
    assert.equal(soundFor('connection_down', s, { now: NOW }), 'critico');
    s.mute_critical_until = '2026-10-30T12:15:00Z';
    assert.equal(isMuted(s, NOW), true);
    assert.equal(soundFor('connection_down', s, { now: NOW }), null);
    assert.equal(isMuted(s, Date.parse('2026-10-30T12:15:01Z')), false);
});

test('o crítico fica calado com todos os sons desligados', () => {
    const s = base();
    s.sound = { message: false, queue: false, assigned: false, sla: false };
    assert.equal(soundFor('connection_down', s, { now: NOW, activated: true }), null);
    s.sound.sla = true;
    assert.equal(soundFor('connection_down', s, { now: NOW, activated: true }), 'critico');
});

test('o crítico só toca depois de um gesto na página', () => {
    const s = base();
    assert.equal(soundFor('connection_down', s, { now: NOW, activated: false }), null);
    assert.equal(soundFor('connection_down', s, { now: NOW, activated: true }), 'critico');
    assert.equal(soundFor('connection_down', s, { now: NOW }), 'critico');
});

test('prazo de silêncio ilegível não cala nada', () => {
    const s = base();
    s.mute_critical_until = 'lixo';
    assert.equal(isMuted(s, NOW), false);
});

test('só crítico e SLA estourado repetem, e só se a repetição estiver ligada', () => {
    const s = base();
    assert.equal(repeatMs('connection_down', s), CRITICAL_REPEAT_MS);
    assert.equal(repeatMs('sla_breached', s), GRAVE_REPEAT_MS);
    assert.equal(repeatMs('message', s), null);
    assert.equal(repeatMs('sla_warn', s), null);
    s.repeat = false;
    assert.equal(repeatMs('connection_down', s), null);
    assert.equal(CRITICAL_REPEAT_MS, 60_000);
    assert.equal(GRAVE_REPEAT_MS, 120_000);
    assert.equal(MAX_REPEATS, 30);
});

test('balão só para os graves, com permissão, ligado e sem SLA desligado', () => {
    const s = base();
    s.desktop_notifications = true;
    assert.equal(wantsBalloon('connection_down', s, 'granted'), true);
    assert.equal(wantsBalloon('sla_breached', s, 'granted'), true);
    assert.equal(wantsBalloon('message', s, 'granted'), false);
    assert.equal(wantsBalloon('connection_down', s, 'denied'), false);
    s.sound.sla = false;
    assert.equal(wantsBalloon('sla_breached', s, 'granted'), false);
    assert.equal(wantsBalloon('connection_down', s, 'granted'), true);
    s.desktop_notifications = false;
    assert.equal(wantsBalloon('connection_down', s, 'granted'), false);
});

test('alerta de backup não toca, não repete e não vira balão', () => {
    assert.equal(soundFor('backup', base()), null);
    assert.equal(repeatMs('backup', base()), null);
    assert.equal(wantsBalloon('backup', { ...base(), desktop_notifications: true }, 'granted'), false);
});

test('o áudio é aberto já no carregamento, para o navegador dizer se o som está liberado', () => {
    class Liberado {
        constructor() {
            this.state = 'running';
        }
    }

    assert.equal(openAudio(Liberado)?.state, 'running');
    assert.equal(openAudio(undefined), null);
    assert.equal(openAudio(class { constructor() { throw new Error('bloqueado'); } }), null);
});

test('a faixa de som só aparece quando há som configurado e o navegador ainda não o liberou', () => {
    const comSom = { sound: { message: true } };

    assert.equal(audioStripHidden(comSom, { state: 'running' }), true);
    assert.equal(audioStripHidden(comSom, { state: 'suspended' }), false);
    assert.equal(audioStripHidden(comSom, null), false);
    assert.equal(audioStripHidden({ sound: { message: false } }, null), true);
});

test('quem já liberou o som neste navegador não vê a faixa de novo a cada refresh', () => {
    const comSom = { sound: { message: true } };

    assert.equal(audioStripHidden(comSom, { state: 'suspended' }, true), true);
    assert.equal(audioStripHidden(comSom, null, true), true);
    assert.equal(audioStripHidden(comSom, { state: 'suspended' }, false), false);
});

test('com alerta crítico ativo e o áudio ainda bloqueado, a faixa volta mesmo para quem já liberou o som antes', () => {
    const comSom = { sound: { message: true } };

    assert.equal(audioStripHidden(comSom, { state: 'suspended' }, true, true), false);
    assert.equal(audioStripHidden(comSom, null, true, true), false);
    assert.equal(audioStripHidden(comSom, { state: 'running' }, true, true), true);
    assert.equal(audioStripHidden({ sound: {} }, { state: 'suspended' }, true, true), true);
});

test('connectionPhase: reconectando nos primeiros 30 s da queda e grave depois', async () => {
    const { RECONNECT_GRACE_MS, connectionPhase } = await import('../../resources/js/alerts-rules.js');
    const t = NOW;

    assert.equal(RECONNECT_GRACE_MS, 30_000);
    assert.equal(connectionPhase(false, 123, t), 'ok');
    assert.equal(connectionPhase(true, t, t), 'reconnecting');
    assert.equal(connectionPhase(true, t, t + 29_999), 'reconnecting');
    assert.equal(connectionPhase(true, t, t + 30_000), 'down');
    assert.equal(connectionPhase(true, null, t), 'down');
    assert.equal(connectionPhase(true, t, t - 5_000), 'reconnecting');
});

test('nextOffline: só unavailable/disconnected/failed derrubam e só connected levanta; o resto mantém', async () => {
    const { nextOffline } = await import('../../resources/js/alerts-rules.js');

    let offline = false;
    const seq = [['connected', false], ['unavailable', true], ['connecting', true], ['unavailable', true], ['failed', true], ['connected', false]];

    for (const [state, expected] of seq) {
        offline = nextOffline(state, offline);
        assert.equal(offline, expected, state);
    }

    assert.equal(nextOffline('connecting', false), false);
    assert.equal(nextOffline('initialized', false), false);
    assert.equal(nextOffline('disconnected', false), true);
});

test('voltar à aba em menos de 60 s com o socket conectado não relê', () => {
    assert.equal(RETURN_REFRESH_MS, 60_000);
    assert.equal(shouldRefreshOnReturn(1000, 60_999, 'connected'), false);
    assert.equal(shouldRefreshOnReturn(1000, 60_999, undefined), false);
});

test('depois de 60 s fora relê', () => {
    assert.equal(shouldRefreshOnReturn(1000, 61_000, 'connected'), true);
});

test('socket fora do ar relê', () => {
    for (const state of ['unavailable', 'disconnected', 'failed', 'connecting', 'initialized']) {
        assert.equal(shouldRefreshOnReturn(1000, 2000, state), true, state);
    }
});

test('sem saber quando saiu ou com relógio para trás relê', () => {
    assert.equal(shouldRefreshOnReturn(null, 5000, 'connected'), true);
    assert.equal(shouldRefreshOnReturn(9000, 5000, 'connected'), true);
});

test('estados do "Agora": canal caído e SLA acendem o ponto; o som da conexão também vale com o servidor fora', async () => {
    const { alertStates } = await import('../../resources/js/alerts-rules.js');
    const vazio = { down: [], breached: 0 };

    assert.deepEqual(alertStates(vazio, 'ok'), { whatsapp: false, sla: false, connection: false, soundConnection: false, dot: false });
    assert.deepEqual(alertStates({ down: ['Loja'], breached: 0 }, 'ok'), { whatsapp: true, sla: false, connection: false, soundConnection: true, dot: true });
    assert.deepEqual(alertStates({ down: [], breached: 2 }, 'ok'), { whatsapp: false, sla: true, connection: false, soundConnection: false, dot: true });
    // Reconectando (primeiros 30 s) não toca nem acende; servidor fora há mais de 30 s mostra a linha, acende o ponto e toca.
    assert.deepEqual(alertStates(vazio, 'reconnecting'), { whatsapp: false, sla: false, connection: false, soundConnection: false, dot: false });
    assert.deepEqual(alertStates(vazio, 'down'), { whatsapp: false, sla: false, connection: true, soundConnection: true, dot: true });
});

test('o estado lido da página: lixo ou página sem o nó mantém o último estado válido', async () => {
    const { parseAlertState } = await import('../../resources/js/alerts-rules.js');
    const antes = { down: ['Loja'], breached: 3, signature: '1@10' };

    assert.deepEqual(parseAlertState('{"down":["A","B"],"breached":2,"signature":"1@10,2@20"}', antes), { down: ['A', 'B'], breached: 2, signature: '1@10,2@20' });
    assert.deepEqual(parseAlertState('{"down":[],"breached":0,"signature":""}', antes), { down: [], breached: 0, signature: '' });
    assert.equal(parseAlertState('{"down":[],"breached":0}', antes), antes, 'sem a assinatura não vale');
    for (const lixo of [undefined, null, '', '{', '[]', '{"down":"A","breached":1}', '{"down":[],"breached":-1}', '{"down":[1],"breached":0}']) {
        assert.equal(parseAlertState(lixo, antes), antes, String(lixo));
    }
});

const queda = (signature, down = ['Loja']) => ({ down, breached: 0, signature });
const vazio = { down: [], breached: 0, signature: '' };

test('toast do WhatsApp: aparece na queda, fica até fechar e volta só com queda nova (canal novo ou o mesmo de novo)', async () => {
    const { toastKinds, closedAfter } = await import('../../resources/js/alerts-rules.js');
    const kinds = (state, closed) => toastKinds(state, 'ok', null, closed);

    assert.deepEqual(kinds(queda('1@100'), {}), ['whatsapp']);
    assert.deepEqual(kinds(vazio, {}), [], 'resolveu: some sozinho');

    const fechado = closedAfter({}, 'whatsapp', queda('1@100,2@200'), 5000);
    assert.deepEqual(kinds(queda('1@100,2@200'), fechado), [], 'fechado: não volta para a mesma ocorrência');
    assert.deepEqual(kinds(queda('2@200', ['Matriz']), fechado), [], 'um canal que volta não reabre o toast');
    assert.deepEqual(kinds(queda('1@100,2@200,3@300'), fechado), ['whatsapp'], 'outro canal caiu');
    assert.deepEqual(kinds(queda('1@900'), fechado), ['whatsapp'], 'o mesmo canal caiu de novo (outro down_since)');
});

test('toast do servidor: nada nos primeiros 30 s, aparece depois, fecha ao voltar e uma queda nova mostra de novo', async () => {
    const { toastKinds, closedAfter } = await import('../../resources/js/alerts-rules.js');

    assert.deepEqual(toastKinds(vazio, 'reconnecting', 1000, {}), []);
    assert.deepEqual(toastKinds(vazio, 'down', 1000, {}), ['server']);
    assert.deepEqual(toastKinds(vazio, 'ok', null, {}), [], 'a conexão voltou');

    const fechado = closedAfter({}, 'server', vazio, 50_000);
    assert.deepEqual(toastKinds(vazio, 'down', 1000, fechado), [], 'fechado depois do início da queda');
    assert.deepEqual(toastKinds(vazio, 'down', 90_000, fechado), ['server'], 'outra queda, depois do fechar');
});

// Cada passo: [estado, fase, tipos de toastKinds nesse momento] e o que o aviso "Conectado de novo" deve listar.
const recuperacao = {
    'queda curta, sem toast: nada': [[[vazio, 'reconnecting', []], []], [[vazio, 'ok', []], []]],
    'queda longa e volta: servidor': [[[vazio, 'down', ['server']], []], [[vazio, 'ok', []], ['server']]],
    'queda longa, toast fechado e volta: servidor': [[[vazio, 'down', ['server']], []], [[vazio, 'down', []], []], [[vazio, 'ok', []], ['server']]],
    'WhatsApp cai e volta: whatsapp': [[[queda('1@100'), 'ok', ['whatsapp']], []], [[vazio, 'ok', []], ['whatsapp']]],
    'dois canais: o primeiro volta sem aviso, o segundo avisa': [
        [[queda('1@100,2@200', ['A', 'B']), 'ok', ['whatsapp']], []],
        [[queda('2@200', ['B']), 'ok', ['whatsapp']], []],
        [[vazio, 'ok', []], ['whatsapp']],
    ],
    'F5 fora do ar por mais de 30 s e volta: servidor': [[[vazio, 'down', ['server']], []], [[vazio, 'ok', []], ['server']]],
    'toast fechado, F5 e volta antes de 30 s: nada': [[[vazio, 'reconnecting', []], []], [[vazio, 'ok', []], []]],
    'avisa uma vez só': [[[vazio, 'down', ['server']], []], [[vazio, 'ok', []], ['server']], [[vazio, 'ok', []], []]],
};

for (const [nome, passos] of Object.entries(recuperacao)) {
    test(`Conectado de novo: ${nome}`, async () => {
        const { toastRecovery } = await import('../../resources/js/alerts-rules.js');
        let appeared = [];

        for (const [[state, phase, kinds], esperado] of passos) {
            const r = toastRecovery(appeared, kinds, state, phase);
            assert.deepEqual(r.recovered, esperado);
            appeared = r.appeared;
        }
    });
}

test('o que foi fechado vem do armazenamento; lixo vale como nada fechado', async () => {
    const { parseClosed, closedAfter } = await import('../../resources/js/alerts-rules.js');
    const fechado = closedAfter(closedAfter({}, 'whatsapp', queda('1@100'), 5000), 'server', vazio, 7000);

    assert.deepEqual(parseClosed(JSON.stringify(fechado)), fechado);
    for (const lixo of [null, '', '{', '[]', '"x"', '{"whatsapp":1,"server":"a"}']) {
        assert.deepEqual(parseClosed(lixo), {}, String(lixo));
    }
});

test('"Som silenciado até HH:MM" só enquanto o silêncio vale', () => {
    const ate = new Date(NOW + 15 * 60_000);
    const hora = ate.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });

    assert.equal(mutedLabel({ mute_critical_until: ate.toISOString() }, NOW), `Som silenciado até ${hora}`);
    assert.equal(mutedLabel({ mute_critical_until: ate.toISOString() }, NOW + 16 * 60_000), '');
    assert.equal(mutedLabel({ mute_critical_until: null }, NOW), '');
});

test('fechar o toast devolve o foco a quem tinha, e só cai no conteúdo sem ele', () => {
    const conteudo = { name: 'conteudo' };
    const toast = { contains: (el) => el.inToast === true };
    const compositor = { isConnected: true, inToast: false };

    assert.equal(returnFocusTarget(compositor, toast, conteudo), compositor);
    assert.equal(returnFocusTarget({ isConnected: false }, toast, conteudo), conteudo, 'saiu da página');
    assert.equal(returnFocusTarget({ isConnected: true, inToast: true }, toast, conteudo), conteudo, 'estava no próprio toast');
    assert.equal(returnFocusTarget(null, toast, conteudo), conteudo);
});

test('o "fechado" do toast é guardado por pessoa', () => {
    assert.notEqual(closedKey(7), closedKey(8));
    assert.equal(closedKey(7), closedKey('7'));
    assert.notEqual(closedKey(null), closedKey(7));
});

test('o texto do WhatsApp caído só repete o nome do canal quando ele diz algo a mais', () => {
    assert.equal(whatsappText(['WhatsApp']), 'WhatsApp desconectado');
    assert.equal(whatsappText(['whatsapp']), 'WhatsApp desconectado');
    assert.equal(whatsappText(['Loja Centro']), 'WhatsApp desconectado: Loja Centro');
    assert.equal(whatsappText(['WhatsApp', 'Loja Centro']), 'WhatsApp desconectado: WhatsApp, Loja Centro');
    assert.equal(whatsappText([]), 'WhatsApp desconectado');
});

test('estado da permissão do navegador: três casos e sem suporte', () => {
    assert.equal(balloonPermission(undefined), 'unsupported');
    assert.equal(balloonPermission('granted'), 'granted');
    assert.equal(balloonPermission('denied'), 'denied');
    assert.equal(balloonPermission('default'), 'default');
});

test('o balão só fica ligado com a permissão concedida', () => {
    assert.equal(balloonOn(true, 'granted'), true);
    for (const state of ['denied', 'default', 'unsupported']) {
        assert.equal(balloonOn(true, state), false);
    }
    assert.equal(balloonOn(false, 'granted'), false);
});
