// Player de áudio do inbox (ver resources/views/livewire/inbox/audio-player.blade.php).
//
// Sem onda conhecida (do servidor ou guardada), o arquivo é buscado uma vez só: a mesma resposta serve para desenhar a onda
// (decodeAudioData) e, como blob, para tocar. Arquivo grande demais ou falha ao decodificar cai para a URL direta, com barras de espera.

import { barCount, bars, fill, idleBars, waveform } from './audio-wave.js';
import { formatTime, heard, recall, recallWave, remember, rememberWave, resumeLabel } from './audio-memory.js';

const SPEEDS = [1, 1.5, 2];
const MAX_DECODE_BYTES = 3_000_000;

async function decode(buffer) {
    const Context = window.AudioContext || window.webkitAudioContext;
    const context = new Context();

    try {
        const audio = await context.decodeAudioData(buffer.slice(0));
        return { wave: waveform(audio.getChannelData(0)), duration: audio.duration };
    } finally {
        context.close();
    }
}

// Acessar `localStorage` pode lançar (modo privado); sem ele o player segue sem memória.
function storage() {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('audioPlayer', () => ({
        src: '',
        playing: false,
        current: 0,
        duration: 0,
        speed: 1,
        bars: [],
        wave: null,
        prepared: false,
        inbound: false,
        id: '',
        width: 0,
        heard: false,
        resumeAt: 0,
        pendingResume: false,
        blobUrl: '',
        knownWave: false,
        gone: false, // destruído (fora da tela): o download em curso não cria blob nem decodifica

        // Declaradas aqui para ficarem no escopo deste player; sem isso o Alpine as grava no x-data mais externo e os players dividem.
        visibility: null,
        resizer: null,
        onOtherPlay: null,

        init() {
            const audio = this.$refs.audio;
            this.src = this.$el.dataset.src;
            this.inbound = this.$el.dataset.inbound === '1';
            this.id = this.$el.dataset.messageId;

            if (this.inbound) {
                const saved = recall(storage(), this.id);
                this.heard = saved.heard;
                this.resumeAt = saved.at;
            }

            // Onda do servidor (vinda do WhatsApp) vale mais que a guardada no navegador; qualquer uma dispensa baixar o arquivo ao aparecer.
            const sent = this.sentWave();
            if (sent) {
                this.knownWave = true;
                this.wave = sent;
                this.duration = Number(this.$el.dataset.seconds) || 0;
            } else {
                // Onda guardada de uma visita anterior: desenha certa desde o primeiro quadro e o arquivo só é pedido no play.
                const wave = recallWave(storage(), this.id);
                if (wave) {
                    this.knownWave = true;
                    this.wave = wave.wave;
                    this.duration = wave.duration;
                }
            }

            // Reagrupa a onda no número de barras que cabe na largura, sem novo download.
            this.resizer = new ResizeObserver((entries) => {
                this.width = entries[0].contentRect.width;
                this.layout();
            });
            this.resizer.observe(this.$refs.wave);

            audio.addEventListener('timeupdate', () => (this.current = audio.currentTime));
            audio.addEventListener('loadedmetadata', () => {
                if (Number.isFinite(audio.duration)) {
                    this.duration = audio.duration;
                    this.applyResume();
                }
            });
            audio.addEventListener('play', () => {
                audio.playbackRate = this.speed;
                this.playing = true;
                window.dispatchEvent(new CustomEvent('audio-player:play', { detail: this.$el }));
            });
            audio.addEventListener('pause', () => {
                this.playing = false;

                // Posição só no pause (não no timeupdate); o fim não conta: o `ended` marca como ouvido.
                if (this.inbound && !audio.ended) {
                    remember(storage(), this.id, audio.currentTime);
                    this.resumeAt = audio.currentTime > 1 ? audio.currentTime : 0;
                }
            });
            audio.addEventListener('ended', () => {
                this.playing = false;
                this.current = 0;

                if (this.inbound) {
                    heard(storage(), this.id);
                    this.heard = true;
                    this.resumeAt = 0;
                }
            });

            // Só um áudio toca por vez, como no WhatsApp Web.
            this.onOtherPlay = (event) => {
                if (event.detail !== this.$el) {
                    audio.pause();
                }
            };
            window.addEventListener('audio-player:play', this.onOtherPlay);

            // Sem onda conhecida (do servidor ou guardada), só busca o arquivo (para decodificar a onda) quando o player aparece na tela.
            if (!this.knownWave) {
                this.visibility = new IntersectionObserver((entries, observer) => {
                    if (entries.some((entry) => entry.isIntersecting)) {
                        observer.disconnect();
                        this.prepare();
                    }
                });
                this.visibility.observe(this.$el);
            }
        },

        // `data-wave`: lista de 64 números; qualquer outra coisa vale como sem onda.
        sentWave() {
            try {
                const wave = JSON.parse(this.$el.dataset.wave);

                return Array.isArray(wave) && wave.length === 64 && wave.every(Number.isFinite) ? wave : null;
            } catch {
                return null;
            }
        },

        // O Alpine chama ao tirar o player da tela (troca de conversa): solta observers, listener global e o blob.
        destroy() {
            this.gone = true;
            this.resizer?.disconnect();
            this.visibility?.disconnect();
            window.removeEventListener('audio-player:play', this.onOtherPlay);

            if (!this.$refs.audio.paused) {
                this.$refs.audio.pause(); // o `pause` grava a posição
            }

            if (this.blobUrl) {
                URL.revokeObjectURL(this.blobUrl);
            }
        },

        // Salta para a posição guardada quando a duração já é conhecida; senão o `loadedmetadata` chama de novo.
        applyResume() {
            const audio = this.$refs.audio;
            const length = Number.isFinite(this.duration) && this.duration > 0 ? this.duration : audio.duration;

            if (this.pendingResume && Number.isFinite(length) && length > 0) {
                this.pendingResume = false;

                if (this.resumeAt > 0 && this.resumeAt < length) {
                    audio.currentTime = this.resumeAt;
                }
            }
        },

        async prepare() {
            if (this.prepared) {
                return;
            }

            this.prepared = true;
            const audio = this.$refs.audio;

            if (this.knownWave) {
                audio.src = this.src;

                return;
            }

            try {
                const response = await fetch(this.src, { credentials: 'same-origin' });
                const size = Number(response.headers.get('content-length') ?? 0);

                if (!response.ok || size > MAX_DECODE_BYTES) {
                    audio.src = this.src;

                    return;
                }

                const buffer = await response.arrayBuffer();

                if (this.gone) {
                    return;
                }

                this.blobUrl = URL.createObjectURL(new Blob([buffer], { type: response.headers.get('content-type') ?? 'audio/ogg' }));
                audio.src = this.blobUrl;

                const decoded = await decode(buffer);
                this.wave = decoded.wave;
                rememberWave(storage(), this.id, { wave: this.wave, duration: decoded.duration });
                this.layout();
                this.duration = this.duration || decoded.duration;
            } catch {
                audio.src = audio.src || this.src;
            }
        },

        get progress() {
            return this.duration > 0 ? Math.min(1, this.current / this.duration) : 0;
        },

        get progressPercent() {
            return Math.round(this.progress * 100);
        },

        // A bolinha da posição, sobre a onda.
        get dotStyle() {
            return `left:${this.progressPercent}%`;
        },

        layout() {
            const count = barCount(this.width);
            this.bars = this.wave ? bars(this.wave, count) : idleBars(count);
        },

        // Altura da barra (0..1 do pico) e cor pelo progresso contínuo: tocada, não tocada ou gradiente na fração.
        barStyle(index) {
            const part = fill(index, this.bars.length, this.progress);
            const idle = 'color-mix(in srgb, var(--color-ink-3) 55%, transparent)';
            const color = part >= 1 ? 'var(--color-ink)' : part <= 0 ? idle : `linear-gradient(90deg, var(--color-ink) ${part * 100}%, ${idle} ${part * 100}%)`;

            return `height:${Math.round(this.bars[index] * 100)}%;background:${color}`;
        },

        get metaLabel() {
            return (!this.playing && resumeLabel(this.resumeAt)) || this.timeLabel;
        },

        get heardLabel() {
            return this.heard ? 'Áudio ouvido' : 'Áudio não ouvido';
        },

        get timeLabel() {
            return this.playing || this.current > 0 ? formatTime(this.current) : formatTime(this.duration);
        },

        async toggle() {
            const audio = this.$refs.audio;

            if (!audio.src) {
                await this.prepare();
            }

            if (audio.paused) {
                // Retoma de onde parou (também depois de trocar de conversa e voltar).
                if (this.inbound && audio.currentTime === 0 && this.resumeAt > 0) {
                    this.pendingResume = true;
                    this.applyResume();
                }

                audio.play().catch(() => (this.playing = false));
            } else {
                audio.pause();
            }
        },

        cycleSpeed() {
            this.speed = SPEEDS[(SPEEDS.indexOf(this.speed) + 1) % SPEEDS.length];
            this.$refs.audio.playbackRate = this.speed;
        },

        seekTo(fraction) {
            if (this.duration > 0) {
                // Também `current`: sem `src` (onda conhecida, antes de tocar) não há `timeupdate` que mova a bolinha.
                this.current = Math.min(1, Math.max(0, fraction)) * this.duration;
                this.$refs.audio.currentTime = this.current;
                this.afterSeek();
            }
        },

        // Depois de um seek a posição pendente perde o sentido; pausado, a nova posição é a guardada (até 1 s apaga).
        afterSeek() {
            const audio = this.$refs.audio;
            this.pendingResume = false;
            this.resumeAt = 0;

            if (this.inbound && audio.paused) {
                remember(storage(), this.id, audio.currentTime);
                this.resumeAt = audio.currentTime > 1 ? audio.currentTime : 0;
            }
        },

        seekFromPointer(event) {
            const rect = event.currentTarget.getBoundingClientRect();
            this.seekTo((event.clientX - rect.left) / rect.width);
        },

        seekStart(event) {
            event.currentTarget.setPointerCapture(event.pointerId);
            this.seekFromPointer(event);
        },

        seekMove(event) {
            if (event.currentTarget.hasPointerCapture(event.pointerId)) {
                this.seekFromPointer(event);
            }
        },

        seekKey(event) {
            const step = { ArrowLeft: -5, ArrowRight: 5 }[event.key];

            if (step !== undefined) {
                event.preventDefault();

                // Como no seekTo: sem duração conhecida a tecla não mexe na posição nem na retomada.
                if (Number.isFinite(this.duration) && this.duration > 0) {
                    // Parte de `current` (sem `src` o `currentTime` do <audio> fica em 0); o `seekTo` limita entre 0 e a duração.
                    this.seekTo((this.current + step) / this.duration);
                }
            }
        },
    }));
});
