// "Digitando…" e "gravando áudio…" do cliente (ver resources/views/livewire/inbox/partials/composer.blade.php e queue.blade.php).
//
// O servidor transmite `client.presence` (`{ticket_id, state}`) pelo canal `inbox`. O estado vive só aqui, num store do Alpine,
// e expira sozinho: cada aviso de digitando/gravando vale `ttl` segundos (rede de segurança se o `paused` nunca chegar), `parou`
// apaga na hora, e a mensagem do cliente (`message.created` de entrada) também.

const LABELS = { digitando: 'digitando…', gravando: 'gravando áudio…' };

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    Alpine.store('clientPresence', {
        states: {},
        timers: {},
        ttlMs: 25000,

        // Estado guardado no servidor (Redis) na montagem e a cada redesenho: quem abre no meio da digitação, ou ganha um cartão, o vê.
        // O que o store já sabe vale mais (veio do Reverb, mais novo que o atributo): só entra o id ausente.
        // shortcut: cada seed reinicia o TTL cheio, e um redesenho lido antes do `clear` pode manter o "digitando…" até um TTL a mais, trocar se houver queixa.
        seed(states, ttlSeconds) {
            this.ttlMs = ttlSeconds * 1000;

            Object.entries(states ?? {}).forEach(([id, state]) => {
                if (!(Number(id) in this.states)) this.set(Number(id), state);
            });
        },

        set(ticketId, state) {
            clearTimeout(this.timers[ticketId]);

            if (!LABELS[state]) {
                delete this.states[ticketId];

                return;
            }

            this.states[ticketId] = state;
            this.timers[ticketId] = setTimeout(() => this.set(ticketId, 'parou'), this.ttlMs);
        },

        label(ticketId) {
            return LABELS[this.states[ticketId]] ?? '';
        },
    });

    // Página de convidado não tem o meta (nem canal autorizado): sem ele a assinatura só daria 403 em /broadcasting/auth.
    if (document.querySelector('meta[name="alert-user"]')?.content) {
        window.Echo?.private('inbox')
            .listen('.client.presence', (e) => Alpine.store('clientPresence').set(e.ticket_id, e.state))
            .listen('.message.created', (e) => e.direction === 'in' && Alpine.store('clientPresence').set(e.ticket_id, 'parou'));
    }
});
