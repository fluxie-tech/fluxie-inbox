// Bandeja de anexos do inbox (ver resources/views/livewire/inbox/partials/composer.blade.php).
//
// Cada arquivo sobe numa requisição própria e só entra na bandeja depois que o servidor o aceita: um arquivo recusado ou
// grande demais não derruba os outros, e o corpo de cada requisição nunca passa dos 16 MB. A mesma entrada serve ao clipe,
// ao Ctrl+V de imagem e ao arrastar para a conversa.

const MAX_BYTES = 16 * 1024 * 1024;

const failed = (file) => `Não foi possível enviar ${file.name}.`;

document.addEventListener('alpine:init', () => {
    // Bloco que o servidor insere já pronto (ex.: a bandeja): nasce fechado e abre no quadro seguinte, para o `x-collapse` animar a entrada.
    window.Alpine.data('revealOnInsert', () => ({
        shown: false,

        init() {
            this.$nextTick(() => {
                this.shown = true;
            });
        },
    }));

    window.Alpine.data('attachTray', ($wire, ticketId) => ({
        uploading: 0,
        dragging: false,
        voiceBusy: false,
        notice: '',

        async addFiles(list) {
            this.notice = '';

            for (const file of Array.from(list ?? [])) {
                if (file.size > MAX_BYTES) {
                    this.notice = `O arquivo ${file.name} passa de 16 MB.`;

                    continue;
                }

                // Sem rede o upload ficaria preso até o tempo limite: avisa já.
                if (navigator.onLine === false) {
                    this.notice = failed(file);

                    continue;
                }

                this.uploading += 1;

                try {
                    await new Promise((resolve) => {
                        const give = () => {
                            this.notice = failed(file);
                            resolve();
                        };

                        $wire.$upload('upload', file, () => resolve($wire.commitUpload(ticketId)), give, () => {}, give);
                    });
                } catch {
                    this.notice = failed(file);
                } finally {
                    this.uploading -= 1;
                }
            }

            // A bandeja pode ter ganhado arquivo: o envio só de anexo também precisa de âncora (ver composer-mode.js).
            this.$dispatch('attachments-changed');
        },

        // A rede caiu: o Livewire cancela um upload por chamada (o mais antigo da fila), então uma por envio em andamento.
        dropUploads() {
            for (let n = this.uploading; n > 0; n--) {
                $wire.$cancelUpload('upload');
            }
        },

        // Seletor de arquivos: sobe o que foi escolhido e limpa o campo, para escolher o mesmo arquivo de novo.
        pickFiles(event) {
            this.addFiles(event.target.files);
            event.target.value = '';
        },

        // A nota interna não leva anexo: colar e arrastar ficam de fora nesse modo (o clipe nem aparece).
        paste(event) {
            if (this.mode === 'note') {
                return;
            }

            const files = event.clipboardData?.files;

            if (files && files.length > 0) {
                event.preventDefault();
                this.addFiles(files);
            }
        },

        drop(event) {
            this.dragging = false;

            if (this.mode === 'note') {
                return;
            }

            this.addFiles(event.dataTransfer?.files);
        },
    }));
});
