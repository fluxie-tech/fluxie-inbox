// Busca fixa da Fila (resources/views/livewire/inbox/queue.blade.php): Esc dentro do campo limpa o termo.
// Fica aqui, e não num `x-data` inline, porque o build CSP do Alpine não aceita método dentro do atributo.
import { clearsOnEscape } from './search-escape.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('queueSearch', () => ({
        escape(event) {
            if (clearsOnEscape(event.target.value ?? '', event)) {
                this.$wire.$set('search', '');
            }
        },
    }));
});
