import assert from 'node:assert/strict';
import test from 'node:test';
import { RETURN_REFRESH_MS, nextDismissExpiry, shouldRefreshOnReturn, GRAVE_REPEAT_MS, CRITICAL_REPEAT_MS, MAX_REPEATS, audioStripHidden, isMuted, openAudio, repeatMs, soundFor, wantsBalloon } from '../../resources/js/alerts-rules.js';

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

test('DISMISSALS: os tempos combinados (1, 2 e 3 min; aviso de volta 10 s; o som saiu da faixa)', async () => {
    const { DISMISSALS } = await import('../../resources/js/alerts-rules.js');

    assert.equal(DISMISSALS.offline.ms, 60000);
    assert.equal(DISMISSALS.whatsapp.ms, 120000);
    assert.equal(DISMISSALS.sla.ms, 180000);
    assert.equal(DISMISSALS.recovered.ms, 10000);
    assert.equal(DISMISSALS.recovered.store, 'session');
    assert.equal(DISMISSALS.audio, undefined);
    assert.equal(DISMISSALS.offline.store, 'local');
});

test('isDismissed: vale dentro do prazo e volta quando vence', async () => {
    const { dismissEntry, isDismissed } = await import('../../resources/js/alerts-rules.js');
    const entry = dismissEntry('offline', NOW, '1');

    assert.equal(entry.until, NOW + 60000);
    assert.equal(isDismissed(entry, NOW + 59999, '1', 'offline'), true);
    assert.equal(isDismissed(entry, NOW + 60000, '1', 'offline'), false);
});

test('isDismissed: assinatura diferente (conexão caiu de novo, outro canal) volta antes do prazo', async () => {
    const { dismissEntry, isDismissed } = await import('../../resources/js/alerts-rules.js');

    assert.equal(isDismissed(dismissEntry('offline', NOW, '1'), NOW + 1000, '2', 'offline'), false);
    assert.equal(isDismissed(dismissEntry('whatsapp', NOW, '3@100'), NOW + 1000, '3@100,4@200', 'whatsapp'), false);
    assert.equal(isDismissed(dismissEntry('whatsapp', NOW, '3@100'), NOW + 1000, '3@100', 'whatsapp'), true);
});

test('isDismissed: SLA só volta quando o número aumenta (15 → 14 segue escondida)', async () => {
    const { dismissEntry, isDismissed } = await import('../../resources/js/alerts-rules.js');
    const entry = dismissEntry('sla', NOW, '15');

    assert.equal(isDismissed(entry, NOW + 1000, '15', 'sla'), true);
    assert.equal(isDismissed(entry, NOW + 1000, '14', 'sla'), true);
    assert.equal(isDismissed(entry, NOW + 1000, '16', 'sla'), false);
});

test('isDismissed: o aviso de volta vale por 10 s com a mesma assinatura e não com outra', async () => {
    const { dismissEntry, isDismissed } = await import('../../resources/js/alerts-rules.js');
    const entry = dismissEntry('recovered', NOW, '1');

    assert.equal(entry.until, NOW + 10000);
    assert.equal(isDismissed(entry, NOW + 9999, '1', 'recovered'), true);
    assert.equal(isDismissed(entry, NOW + 10000, '1', 'recovered'), false);
    assert.equal(isDismissed(entry, NOW + 1000, '2', 'recovered'), false);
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

test('isDismissed: entrada ausente, corrompida ou de tipo errado não esconde nada', async () => {
    const { isDismissed } = await import('../../resources/js/alerts-rules.js');

    for (const entry of [null, undefined, 'x', 1, {}, { until: 'amanhã', signature: '1' }, { until: NOW + 1000 }, { until: NaN, signature: '1' }]) {
        assert.equal(isDismissed(entry, NOW, '1', 'offline'), false);
    }

    assert.equal(isDismissed({ until: NOW + 1000, signature: '1' }, NOW, '1', 'desconhecido'), false);
});

test('isDismissed: prazo absurdamente no futuro (relógio mudou) não esconde para sempre', async () => {
    const { isDismissed } = await import('../../resources/js/alerts-rules.js');

    assert.equal(isDismissed({ until: NOW + 365 * 24 * 3600 * 1000, signature: '1' }, NOW, '1', 'offline'), false);
});

test('isDismissed: WhatsApp só volta com canal novo ou queda nova; um canal que se recupera não reabre', async () => {
    const { dismissEntry, isDismissed } = await import('../../resources/js/alerts-rules.js');
    const entry = dismissEntry('whatsapp', NOW, '3@100,4@200');

    assert.equal(isDismissed(entry, NOW + 1000, '4@200', 'whatsapp'), true);
    assert.equal(isDismissed(entry, NOW + 1000, '3@100,4@200', 'whatsapp'), true);
    assert.equal(isDismissed(entry, NOW + 1000, '3@100,4@200,5@300', 'whatsapp'), false);
    assert.equal(isDismissed(entry, NOW + 1000, '3@999', 'whatsapp'), false);
});

test('isDismissed: assinatura de SLA que não é número não esconde nada', async () => {
    const { isDismissed } = await import('../../resources/js/alerts-rules.js');

    assert.equal(isDismissed({ until: NOW + 1000, signature: 'abc' }, NOW, '16', 'sla'), false);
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

test('nextDismissExpiry devolve o menor prazo futuro e ignora vencidos e permanentes', () => {
    const now = 1_000_000;

    assert.equal(nextDismissExpiry([{ until: now + 5000 }, { until: now + 1000 }, { until: now - 1 }, { until: null }], now), 1000);
    assert.equal(nextDismissExpiry([{ until: now - 1 }, { until: null }], now), null);
    assert.equal(nextDismissExpiry([], now), null);
});

test('nextDismissExpiry respeita o teto de 2x a regra', () => {
    const now = 1_000_000;

    assert.equal(nextDismissExpiry([{ kind: 'offline', until: now + 120_001 }], now), null);
    assert.equal(nextDismissExpiry([{ kind: 'offline', until: now + 120_000 }], now), 120_000);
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

test('o que foi fechado vem do armazenamento; lixo vale como nada fechado', async () => {
    const { parseClosed, closedAfter } = await import('../../resources/js/alerts-rules.js');
    const fechado = closedAfter(closedAfter({}, 'whatsapp', queda('1@100'), 5000), 'server', vazio, 7000);

    assert.deepEqual(parseClosed(JSON.stringify(fechado)), fechado);
    for (const lixo of [null, '', '{', '[]', '"x"', '{"whatsapp":1,"server":"a"}']) {
        assert.deepEqual(parseClosed(lixo), {}, String(lixo));
    }
});
