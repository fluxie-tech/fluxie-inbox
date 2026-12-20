// Fila no celular (queue.blade.php): rolando para baixo, o cabeçalho (busca e filtros) e o "Nova conversa" saem do caminho e a
// lista ganha a tela; rolando para cima, voltam. A lista marca `data-down` e o CSS (app.css) faz o resto, só abaixo de `lg`.

// Para baixo só depois de passar a altura do cabeçalho; tremidas menores que `step` não mudam nada (null).
export function scrollDirection(before, now, { step = 8, past = 56 } = {}) {
    if (now <= past) {
        return 'up';
    }

    if (Math.abs(now - before) < step) {
        return null;
    }

    return now > before ? 'down' : 'up';
}

if (typeof document !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('queueScroll', () => ({
            last: 0,

            onScroll() {
                const list = this.$el;
                const direction = scrollDirection(this.last, list.scrollTop);

                this.last = list.scrollTop;

                if (direction === null) {
                    return;
                }

                // Com texto na busca o cabeçalho fica: ele diz o que está filtrado.
                const searching = (list.closest('section')?.querySelector('[data-testid="queue-search-field"]')?.value ?? '') !== '';

                list.toggleAttribute('data-down', direction === 'down' && !searching);
            },
        }));
    });
}
