// Fila no celular (queue.blade.php): rolando para baixo, o cabeçalho (busca e filtros) e o "Nova conversa" saem do caminho e a
// lista ganha a tela; rolando para cima, voltam. A marca é a classe `queue-down` no `<html>`, fora do componente: o redesenho da Fila
// (Livewire) apagaria um atributo posto na lista. O CSS (app.css) faz o resto, só abaixo de `lg`.

// Para baixo só depois de passar a altura do cabeçalho e com folga para rolar (`room`, o que a lista rola a mais): sem ela, esconder o
// cabeçalho aumentaria a lista, a rolagem voltaria ao topo e o cabeçalho voltaria, num pisca-pisca. Tremidas menores que `step` não mudam nada (null).
export function scrollDirection(before, now, { step = 8, past = 56, room = Infinity, minRoom = 160 } = {}) {
    if (now <= past || room < minRoom) {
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
                const direction = scrollDirection(this.last, list.scrollTop, { room: list.scrollHeight - list.clientHeight });

                this.last = list.scrollTop;

                if (direction === null) {
                    return;
                }

                // Com texto na busca o cabeçalho fica: ele diz o que está filtrado.
                const searching = (list.closest('section')?.querySelector('[data-testid="queue-search-field"]')?.value ?? '') !== '';

                document.documentElement.classList.toggle('queue-down', direction === 'down' && !searching);
            },

            // Sair da Fila (outra tela, ou a conversa no celular) não deixa o cabeçalho escondido para a volta.
            destroy() {
                document.documentElement.classList.remove('queue-down');
            },
        }));
    });
}
