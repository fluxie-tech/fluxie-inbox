// Gravador de mensagem de voz do inbox (ver resources/views/livewire/inbox/partials/composer.blade.php).
//
// Fluxo: gravar -> ouvir -> regravar, descartar ou enviar. Enquanto grava, avisa o servidor a cada poucos segundos para o
// cliente ver "gravando áudio…"; ao parar ou descartar, avisa que parou. O arquivo sobe como `voice` e o servidor o envia
// como mensagem de voz. O WebM/Opus do Chrome vira OGG/Opus no navegador (sem recodificar, ver voice-config.js e
// webm-to-ogg.js); o que não puder virar é descartado e o atendente vê "Não foi possível preparar a gravação. Grave de novo."
// (o WebM não vai ao servidor).

import { askConfirm } from './confirm-dialog.js';
import { anchorFor, newSendKey, visibleMax } from './draft-store.js';
import { VOICE_BITS_PER_SECOND, VOICE_CONSTRAINTS, voiceFile } from './voice-config.js';

const MAX_SECONDS = 300;
const MIN_SECONDS = 1;
const HEARTBEAT_MS = 4000;
const SEND_ERROR = 'Não foi possível enviar o áudio. Tente de novo.';
const MIME_CANDIDATES = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus'];

document.addEventListener('alpine:init', () => {
    window.Alpine.data('voiceRecorder', ($wire, ticketId) => ({
        phase: 'idle',
        seconds: 0,
        url: null,
        error: '',
        sending: false,
        recorder: null,
        stream: null,
        chunks: [],
        blob: null,
        mime: '',
        timer: null,
        beat: null,
        starting: false,
        destroyed: false,

        // O maior id de mensagem na tela quando começou a gravar (ver `anchorFor`): se alguém respondeu depois, o servidor pergunta.
        anchor: null,

        // O código da gravação na prévia: o "Tente de novo" repete o mesmo e o servidor não envia duas vezes; regravar gera outro.
        voiceKey: null,

        get clock() {
            const minutes = Math.floor(this.seconds / 60);

            return `${minutes}:${String(this.seconds % 60).padStart(2, '0')}`;
        },

        setPhase(phase) {
            this.phase = phase;
            window.dispatchEvent(new CustomEvent('voice-phase', { detail: phase }));
        },

        async start() {
            this.error = '';

            if (this.phase !== 'idle' || this.starting) {
                return;
            }

            if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === 'undefined') {
                this.error = 'Este navegador não grava áudio.';

                return;
            }

            this.starting = true;

            try {
                this.stream = await navigator.mediaDevices.getUserMedia(VOICE_CONSTRAINTS);
            } catch {
                this.error = 'Permita o microfone no navegador para gravar.';

                return;
            } finally {
                this.starting = false;
            }

            // Saiu da tela ou já começou outra gravação enquanto o navegador pedia permissão: devolve o microfone e não avisa.
            if (this.destroyed || this.phase !== 'idle') {
                this.releaseStream();

                return;
            }

            const supported = MIME_CANDIDATES.find((type) => MediaRecorder.isTypeSupported(type));

            // Sem WebM/Opus nem OGG/Opus (Safari) não há como montar o OGG; avisa antes de gravar em vão.
            if (!supported) {
                this.releaseStream();
                this.error = 'Este navegador não grava mensagem de voz. Use o Chrome, Edge ou Firefox.';

                return;
            }

            this.recorder = new MediaRecorder(this.stream, { mimeType: supported, audioBitsPerSecond: VOICE_BITS_PER_SECOND });
            this.mime = this.recorder.mimeType || supported;
            this.chunks = [];
            this.recorder.ondataavailable = (event) => {
                if (event.data.size > 0) {
                    this.chunks.push(event.data);
                }
            };
            this.recorder.onstop = () => this.finish();
            this.recorder.start(250);

            this.seconds = 0;
            this.anchor = anchorFor({ anchor: null, visibleMax: visibleMax(), event: 'start' });
            this.setPhase('recording');
            this.timer = setInterval(() => {
                this.seconds += 1;

                if (this.seconds >= MAX_SECONDS) {
                    this.error = 'Limite de 5 minutos: a gravação parou.';
                    this.stop();
                }
            }, 1000);
            $wire.recording(true, ticketId);
            this.beat = setInterval(() => $wire.recording(true, ticketId), HEARTBEAT_MS);
        },

        stop() {
            this.clearTimers();

            if (this.recorder?.state === 'recording') {
                this.recorder.stop();
            }
        },

        async finish() {
            this.releaseStream();

            if (this.seconds < MIN_SECONDS) {
                this.discard();

                return;
            }

            const file = await voiceFile(new Blob(this.chunks, { type: this.mime }), this.mime);

            // Descartou enquanto o arquivo era preparado: nada de prévia.
            if (this.phase !== 'recording') {
                return;
            }

            if (!file) {
                this.discard();
                this.error = 'Não foi possível preparar a gravação. Grave de novo.';

                return;
            }

            this.blob = file.blob;
            this.mime = file.mime;
            this.url = URL.createObjectURL(this.blob);
            this.voiceKey = newSendKey();
            this.setPhase('preview');
            $wire.recording(false, ticketId);
        },

        discard() {
            const wasRecording = this.phase === 'recording';

            this.clearTimers();

            if (this.recorder?.state === 'recording') {
                this.recorder.onstop = null;
                this.recorder.stop();
            }

            this.releaseStream();

            if (this.url) {
                URL.revokeObjectURL(this.url);
            }

            this.url = null;
            this.blob = null;
            this.chunks = [];
            this.sending = false;
            this.anchor = null;
            this.voiceKey = null;
            this.setPhase('idle');

            if (wasRecording) {
                $wire.recording(false, ticketId);
            }
        },

        rerecord() {
            this.discard();
            this.start();
        },

        send() {
            if (!this.blob || this.sending) {
                return;
            }

            this.error = '';

            // Sem rede o upload ficaria preso até o tempo limite: avisa já, e a prévia fica para tentar de novo.
            if (navigator.onLine === false) {
                this.error = SEND_ERROR;

                return;
            }

            this.sending = true;

            const file = new File([this.blob], 'audio.ogg', { type: this.mime });
            const give = () => {
                this.sending = false;
                this.error = SEND_ERROR;
            };

            $wire.$upload(
                'voice',
                file,
                async () => {
                    try {
                        let sent = await $wire.sendVoice(ticketId, this.anchor, false, this.voiceKey);

                        // Alguém respondeu enquanto gravava: a gravação já subida fica no servidor; "Enviar" reenvia a mesma, "Cancelar" mantém a prévia.
                        if ($wire.confirmSendQuestion) {
                            if (!(await askConfirm($wire.confirmSendQuestion, 'Enviar'))) {
                                await $wire.dismissSendQuestion();
                                this.sending = false;

                                return;
                            }

                            sent = await $wire.sendVoice(ticketId, this.anchor, true, this.voiceKey);
                        }

                        // Recusado pelo servidor (erro, assumir perdido): a prévia fica para tentar de novo.
                        if (sent === false) {
                            this.sending = false;

                            return;
                        }

                        this.discard();
                    } catch {
                        this.sending = false;
                        this.error = SEND_ERROR;
                    }
                },
                give,
                () => {},
                give,
            );
        },

        // A rede caiu: solta o upload preso (o voiceKey fica, o "Tente de novo" repete o mesmo envio).
        dropUploads() {
            if (this.sending) {
                $wire.$cancelUpload('voice');
            }
        },

        clearTimers() {
            clearInterval(this.timer);
            clearInterval(this.beat);
            this.timer = null;
            this.beat = null;
        },

        releaseStream() {
            this.stream?.getTracks().forEach((track) => track.stop());
            this.stream = null;
        },

        // O elemento saiu da tela (outro ticket, navegação): libera o microfone e avisa que parou de gravar.
        destroy() {
            this.destroyed = true;
            this.discard();
        },
    }));
});
