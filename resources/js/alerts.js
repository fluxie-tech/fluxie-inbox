// Som e balão dos alertas, um módulo só (o "olhar" fica nas faixas do servidor; aqui só se decide tocar ou não).
// As regras puras estão em alerts-rules.js. Dois tipos de gatilho:
//   - estado: o que o Banner publica (canal caído, SLA estourado, `data-alert-state`) liga e desliga o som repetido, então quem abre
//     a tela no meio de uma queda também ouve, e a repetição para sozinha quando o estado some;
//   - evento: mensagem, fila, atribuição e SLA chegam pelo canal privado do usuário e tocam uma vez.
import { MAX_REPEATS, RECONNECT_GRACE_MS, alertStates, audioStripHidden, connectionPhase, parseAlertState, nextOffline, openAudio, repeatMs, shouldRefreshOnReturn, soundFor, wantsBalloon } from './alerts-rules';

const DEFAULTS = { sound: {}, volume: 70, repeat: true, desktop_notifications: false, mute_critical_until: null };

// Três tons fixos sintetizados (sem arquivos): o navegador só libera áudio depois de um clique.
const TONES = {
    comum: [[880, 0.16]],
    sla: [[660, 0.16], [880, 0.16]],
    critico: [[988, 0.2], [740, 0.2], [988, 0.2]],
};

// Estados do servidor que o Banner publica (canais caídos, SLA estourado): o sino e o som leem daqui, não das faixas.
// O store vive fora do body, então sobrevive ao `wire:navigate`.
let published = { down: [], breached: 0, signature: '' };
// Até quando o som crítico está silenciado (ISO ou null); o sino mostra a confirmação. Fica fora de `published`: não vem do Banner.
let muteUntil = null;

// `phase`: a conexão com o servidor ('ok', 'reconnecting', 'down'); nasce só no navegador (com o servidor fora o Livewire não redesenha).
document.addEventListener('alpine:init', () => window.Alpine.store('alertState', { ...published, phase: 'ok', droppedAt: null, muteUntil }));

function publish(state) {
    published = state;

    const store = window.Alpine?.store('alertState');

    if (store) {
        Object.assign(store, state);
    }
}

function publishMute(value) {
    muteUntil = value ?? null;

    const store = window.Alpine?.store('alertState');

    if (store) {
        store.muteUntil = muteUntil;
    }
}

const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content;

function parse(raw) {
    try {
        return { ...DEFAULTS, ...JSON.parse(raw ?? '{}') };
    } catch {
        return { ...DEFAULTS };
    }
}

function start(id) {
    let settings = parse(meta('alert-settings'));
    publishMute(settings.mute_critical_until);
    const AudioClass = window.AudioContext || window.webkitAudioContext;
    // Aberto já aqui: o estado dele diz se o navegador libera o som; a faixa acompanha as mudanças (`statechange`).
    let audio = openAudio(AudioClass);
    let leader = false;
    let offline = false;
    let droppedAt = null; // o instante da queda atual da conexão com o servidor; também é a assinatura do aviso (uma queda nova tem outra)
    let graceTimer = null;
    const loops = new Map();
    let rawState = null;

    // O nó do Banner some e volta no meio de um `wire:navigate`: sem ele vale o último estado, para o som não parar e recomeçar.
    function readState() {
        const raw = document.querySelector('[data-alert-state]')?.dataset.alertState;

        if (raw !== undefined && raw !== rawState) {
            rawState = raw;
            publish(parseAlertState(raw, published));
        }
    }

    const states = () => alertStates(published, connectionPhase(offline, droppedAt, Date.now()));

    const openTicket = () => {
        const value = document.querySelector('[data-open-ticket]')?.dataset.openTicket;

        return value ? Number(value) : null;
    };

    const context = () => (audio ??= new AudioClass());
    // O navegador lembra que o som já foi liberado aqui (localStorage pode estar bloqueado: nesse caso a faixa só segue o estado real).
    const remembered = () => {
        try {
            return localStorage.getItem('fluxie-alerts-audio') === '1';
        } catch {
            return false;
        }
    };
    const remember = () => {
        try {
            localStorage.setItem('fluxie-alerts-audio', '1');
        } catch {
            // sem armazenamento: a faixa volta a cada refresh, como antes
        }
    };

    function play(kind, ignoreLeader = false) {
        const ctx = context();

        if ((!leader && !ignoreLeader) || ctx.state !== 'running') {
            return;
        }

        let at = ctx.currentTime;

        for (const [freq, length] of TONES[kind] ?? []) {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = kind === 'critico' ? 'square' : 'sine';
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.0001, at);
            gain.gain.exponentialRampToValueAtTime(Math.max(0.0001, (settings.volume / 100) * 0.4), at + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, at + length);
            osc.connect(gain).connect(ctx.destination);
            osc.start(at);
            osc.stop(at + length + 0.02);
            at += length + 0.06;
        }
    }

    async function unlock() {
        const ctx = context();

        if (ctx.state !== 'running') {
            await ctx.resume().catch(() => {});
        }

        if (ctx.state === 'running') {
            remember();
        }

        render();
    }

    function balloon(kind) {
        if (!leader || !wantsBalloon(kind, settings, window.Notification?.permission)) {
            return;
        }

        const [title, body] = kind === 'connection_down'
            ? ['WhatsApp desconectado', 'Reconecte em Configurações > Canais.']
            : ['Conversa atrasada', 'Há conversas esperando além do prazo.'];

        // Sem texto de cliente, de propósito.
        new Notification(title, { body, tag: `fluxie-${kind}`, silent: true });
    }

    function once(kind, ctx = {}) {
        const sound = soundFor(kind, settings, {
            ...ctx,
            openTicketId: openTicket(),
            focused: document.hasFocus(),
            now: Date.now(),
            activated: navigator.userActivation?.hasBeenActive,
        });

        if (sound) {
            play(sound);
        }
    }

    function loop(key, kind) {
        if (loops.has(key)) {
            return;
        }

        once(kind);
        balloon(kind);

        if (repeatMs(kind, settings) === null) {
            loops.set(key, { timer: null });

            return;
        }

        // Relê a regra a cada volta: silenciar ou desligar a repetição vale na hora.
        let count = 1;
        const tick = () => {
            const every = repeatMs(kind, settings);

            if (++count > MAX_REPEATS || every === null) {
                loops.set(key, { timer: null });

                return;
            }

            once(kind);
            loops.set(key, { timer: setTimeout(tick, every) });
        };
        loops.set(key, { timer: setTimeout(tick, repeatMs(kind, settings)) });
    }

    function stop(key) {
        clearTimeout(loops.get(key)?.timer);
        loops.delete(key);
    }

    const STATES = [
        { key: 'connection', kind: 'connection_down', active: () => states().soundConnection },
        { key: 'sla', kind: 'sla_breached', active: () => states().sla },
    ];

    function render() {
        const phase = connectionPhase(offline, droppedAt, Date.now());

        // Nos primeiros 30 s ("reconnecting") nada aparece; depois o sino mostra a linha e o ponto (lê `phase` do store).
        const store = window.Alpine?.store('alertState');

        if (store) {
            store.phase = phase;
            store.droppedAt = droppedAt;
        }

        const silent = audioStripHidden(settings, audio, remembered(), STATES.some((state) => state.active()));

        // Aviso de som desligado mora no sino: a linha do popover, o ícone no botão e o texto para leitor de tela.
        document.querySelectorAll('[data-audio-row], [data-audio-icon]').forEach((node) => (node.hidden = silent));

        const status = document.getElementById('alerts-audio-status');
        const message = silent ? '' : 'Som desligado neste navegador';

        // Só quando muda: reescrever o mesmo texto não reanuncia a cada sync.
        if (status && status.textContent !== message) {
            status.textContent = message;
        }

        document.dispatchEvent(new CustomEvent('alerts:rendered'));
    }

    function sync() {
        readState();

        for (const state of STATES) {
            state.active() ? loop(state.key, state.kind) : stop(state.key);
        }

        render();
    }

    // Uma aba só toca: a primeira que pega o lock; sem Web Locks, um batimento no localStorage.
    if (navigator.locks) {
        navigator.locks.request('fluxie-alerts-leader', () => {
            leader = true;
            sync();

            return new Promise(() => {});
        });
    } else {
        const tab = Math.random().toString(36).slice(2);
        const claim = () => {
            const held = JSON.parse(localStorage.getItem('fluxie-alerts-leader') ?? 'null');

            leader = !held || held.tab === tab || Date.now() - held.at > 3000;

            if (leader) {
                localStorage.setItem('fluxie-alerts-leader', JSON.stringify({ tab, at: Date.now() }));
            }
        };
        claim();
        setInterval(claim, 1000);
    }

    // Reavalia ao fim de cada requisição Livewire (o servidor pode ter trocado as faixas); sem observar o documento.
    // setTimeout, e não requestAnimationFrame: o navegador pausa o quadro em aba escondida, e a aba que toca o som (a líder) pode estar em segundo plano.
    let pending = null;
    const schedule = () => {
        clearTimeout(pending);
        pending = setTimeout(sync, 0);
    };
    const hookCommit = () => window.Livewire.hook('commit', ({ succeed, fail }) => {
        succeed(schedule);
        fail(schedule);
    });
    window.Livewire ? hookCommit() : document.addEventListener('livewire:init', hookCommit, { once: true });
    document.addEventListener('livewire:navigated', sync);

    // Qualquer clique ou tecla libera o áudio (a política do navegador pede um gesto).
    document.addEventListener('click', (event) => {
        if (event.target.closest('#alerts-audio-enable')) {
            unlock().then(() => play('comum', true));
        } else if (audio === null || audio.state !== 'running') {
            unlock();
        }
    }, { capture: true });
    document.addEventListener('keydown', () => (audio?.state === 'running' ? null : unlock()), { capture: true });

    window.addEventListener('alerts-preview', async (event) => {
        await unlock();
        play(Object.hasOwn(TONES, event.detail?.kind) ? event.detail.kind : 'comum', true);
    });

    const listenSettings = () => Livewire.on('alert-settings-updated', (payload) => {
        const next = payload?.settings ?? payload?.[0]?.settings ?? payload?.[0];

        if (next) {
            settings = parse(JSON.stringify(next));
            publishMute(settings.mute_critical_until);
            sync();
        }
    });
    window.Livewire ? listenSettings() : document.addEventListener('livewire:init', listenSettings);

    window.Echo?.private(`users.${id}`)
        .listen('.message.created', (e) => e.direction === 'in' && once('message', { ticketId: e.ticket_id }))
        .listen('.alert.queue', (e) => once('queue', { ticketId: e.ticket_id }))
        .notification((n) => {
            if (['assigned', 'mention', 'sla_warn'].includes(n.kind)) {
                once(n.kind, { ticketId: n.ticket_id });
            } else if (n.kind === 'sla_breached') {
                once('sla_breached');
            }
        });

    // Falha de conexão do navegador com o nosso servidor: segundo alerta crítico. O Reverb não reenvia o que se perdeu,
    // então ao voltar a tela recarrega o estado.
    window.Echo?.connector?.pusher?.connection?.bind('state_change', ({ current }) => {
        const down = nextOffline(current, offline);

        if (down !== offline) {
            offline = down;
            droppedAt = down ? Date.now() : null;
            clearTimeout(graceTimer);
            // Na virada de âmbar para vermelho nada mais muda: o timer chama o sync (som, balão e aviso).
            graceTimer = down ? setTimeout(sync, RECONNECT_GRACE_MS + 50) : null;

            sync();

            if (!down && window.Livewire) {
                Livewire.dispatch('alerts-refresh');
                // O que aconteceu durante a queda não vem de novo: fila, conversa e ficha do inbox também releem o banco.
                Livewire.dispatch('realtime-reconnected');
            }
        }
    });

    // Aba que volta ao primeiro plano: o Reverb não perde nada em poucos segundos, então só relê (sino, faixas, fila, conversa, ficha)
    // depois de 60 s fora ou com o socket fora do ar.
    let hiddenAt = null;
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            hiddenAt = Date.now();
        } else if (window.Livewire && shouldRefreshOnReturn(hiddenAt, Date.now(), window.Echo?.connector?.pusher?.connection?.state)) {
            Livewire.dispatch('alerts-refresh');
            Livewire.dispatch('realtime-reconnected');
        }
    });

    audio?.addEventListener('statechange', render);
    // Se o navegador já libera o som (permissão do site), isto o ativa sem clique; senão fica suspenso e a faixa pede o clique.
    audio?.resume().catch(() => {});

    sync();
}

const userId = meta('alert-user');

if (userId) {
    start(Number(userId));
}
