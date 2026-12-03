import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

import { authDelay, RECONNECT_JITTER_MS } from './presence-state';

const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content;
const url = new URL(meta('reverb-url') || window.location.origin);
const tls = url.protocol === 'https:';

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: meta('reverb-key'),
    wsHost: url.hostname,
    wsPort: url.port || 80,
    wssPort: url.port || 443,
    forceTLS: tls,
    enabledTransports: ['ws', 'wss'],
    // Mesmo POST padrão do Echo; numa reconexão em massa cada aba espera um atraso aleatório antes de reautorizar os canais.
    channelAuthorization: {
        customHandler: ({ socketId, channelName }, callback) => {
            setTimeout(() => {
                fetch('/broadcasting/auth', {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': meta('csrf-token') ?? '',
                    },
                    body: new URLSearchParams({ socket_id: socketId, channel_name: channelName }),
                })
                    .then((r) => (r.ok ? r.json() : Promise.reject(new Error(`HTTP ${r.status}`))))
                    .then((data) => callback(null, data), (error) => callback(error, null));
            }, authDelay({ reconnecting, channelName }));
        },
    },
});

// "Reconectando" = a conexão já esteve de pé e caiu; vale até o fim da janela de atraso depois de reconectar.
let reconnecting = false;
let everConnected = false;
let settle = null;

window.Echo.connector?.pusher?.connection?.bind('state_change', ({ current }) => {
    if (current === 'connected') {
        everConnected = true;
        clearTimeout(settle);
        settle = setTimeout(() => (reconnecting = false), RECONNECT_JITTER_MS + 2000);
    } else if (everConnected) {
        clearTimeout(settle);
        reconnecting = true;
    }
});
