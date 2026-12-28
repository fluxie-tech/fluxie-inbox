import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

import { authDelay, createAuthBatcher, createAuthHandler, RECONNECT_JITTER_MS } from './presence-state';

const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content;
const url = new URL(meta('reverb-url') || window.location.origin);
const tls = url.protocol === 'https:';

// Janela em que os pedidos de autorização se juntam: os canais de uma tela são assinados na mesma leva.
const AUTH_WINDOW_MS = 20;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: meta('reverb-key'),
    wsHost: url.hostname,
    wsPort: url.port || 80,
    wssPort: url.port || 443,
    forceTLS: tls,
    enabledTransports: ['ws', 'wss'],
    // Os canais assinados juntos vão num POST só; numa reconexão em massa cada aba espera um atraso aleatório antes de reautorizar os de presença.
    channelAuthorization: {
        customHandler: createAuthHandler({
            request: createAuthBatcher((socketId, channels) => fetch('/broadcasting/auth-lote', {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    Accept: 'application/json',
                    // Sem meta "csrf-token" nas views: o token é o do Livewire (`data-csrf`), como em activity.js. O Laravel 13 também aceita o mesmo site (`Sec-Fetch-Site`), mas só os navegadores novos o mandam.
                    'X-CSRF-TOKEN': document.querySelector('[data-csrf]')?.getAttribute('data-csrf') ?? '',
                },
                body: new URLSearchParams([['socket_id', socketId], ...channels.map((name) => ['channels[]', name])]),
            }), AUTH_WINDOW_MS),
            currentSocketId: () => window.Echo?.socketId?.(),
            delayFor: (channelName) => authDelay({ reconnecting, channelName, random: () => jitter }),
        }),
    },
});

// "Reconectando" = a conexão já esteve de pé e caiu; vale até o fim da janela de atraso depois de reconectar.
let reconnecting = false;
let everConnected = false;
let settle = null;
// Um sorteio por queda, e não por canal: os de presença voltam juntos, no mesmo pedido.
let jitter = 0;

window.Echo.connector?.pusher?.connection?.bind('state_change', ({ current }) => {
    if (current === 'connected') {
        everConnected = true;
        clearTimeout(settle);
        settle = setTimeout(() => (reconnecting = false), RECONNECT_JITTER_MS + 2000);
    } else if (everConnected) {
        clearTimeout(settle);
        reconnecting = true;
        jitter = Math.random();
    }
});
