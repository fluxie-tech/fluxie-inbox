// Sair do editor com mudança não salva. O Livewire dispara `livewire:navigate` (cancelável) em link, Ctrl+K e Voltar/Avançar;
// fechar ou recarregar a aba só tem o `beforeunload`. O diálogo próprio ("Salvar e sair") fica no editor.blade.php.

/** 'pass' deixa o Livewire seguir; 'ask' e 'ask-history' cancelam e perguntam (no Voltar a URL já trocou, e a entrada do editor volta). */
export function planLeave({ dirty, defaultPrevented = false, history = false }) {
    if (!dirty || defaultPrevented) {
        return 'pass';
    }

    return history ? 'ask-history' : 'ask';
}

/** 'save' só sai se o servidor gravou (grafo recusado fica no editor, com os erros). */
export function planChoice({ choice, saved }) {
    if (choice === 'discard' || (choice === 'save' && saved)) {
        return 'leave';
    }

    return 'stay';
}

/** Entre o clique e o `livewire:navigate` passam milissegundos. */
const PRESS_MAX_MS = 2000;

export function createLeaveGuard({ win, isDirty, ask, now = Date.now }) {
    let armed = false;
    let entry = null;
    let pending = null;
    let pressed = null;
    let pressedAt = 0;

    // O clique do mouse num link do menu navega sem passar o foco para ele: quem tem o foco segue sendo o botão de antes (a paleta). O teclado já deixa o foco no link.
    const onPress = (event) => {
        pressed = event.target?.closest?.('a[href]') ?? null;
        pressedAt = now();
    };
    const onKey = () => (pressed = null);

    const onNavigate = (event) => {
        const plan = planLeave({ dirty: isDirty(), defaultPrevented: event.defaultPrevented, history: event.detail?.history });

        if (plan === 'pass') {
            return;
        }

        event.preventDefault();

        if (plan === 'ask-history') {
            win.history.pushState(entry.state, '', entry.url);
        }

        if (pending === null) {
            pending = { url: String(event.detail.url), history: plan === 'ask-history' };
            ask();
        }
    };

    const onUnload = (event) => {
        if (isDirty()) {
            event.preventDefault();
            event.returnValue = '';
        }
    };

    return {
        get pending() {
            return pending;
        },

        /** O link clicado agora há pouco (null se a saída veio do teclado, que já deixa o foco no lugar certo): para onde o foco volta em "Continuar editando". */
        get pressed() {
            // Clique que não navegou (âncora #, outra aba, arrastar): o link fica velho e um Voltar muito depois não pode devolver o foco a ele.
            return now() - pressedAt < PRESS_MAX_MS ? pressed : null;
        },

        arm() {
            if (armed) {
                return;
            }

            armed = true;
            entry = { state: win.history.state, url: win.location.href };
            // Captura na janela: roda antes do history-fresh.js (que recarrega no Voltar) e antes de qualquer ouvinte do document.
            win.addEventListener('livewire:navigate', onNavigate, true);
            win.addEventListener('beforeunload', onUnload);
            win.addEventListener('pointerdown', onPress, true);
            win.addEventListener('keydown', onKey, true);
        },

        disarm() {
            armed = false;
            win.removeEventListener('livewire:navigate', onNavigate, true);
            win.removeEventListener('beforeunload', onUnload);
            win.removeEventListener('pointerdown', onPress, true);
            win.removeEventListener('keydown', onKey, true);
        },

        /** Confirmada a saída: desarma (o aviso nativo também) e só então segue. No Voltar, o destino está uma entrada atrás da que foi reposta. */
        leave() {
            if (pending === null) {
                return;
            }

            const { url, history } = pending;

            pending = null;
            this.disarm();

            if (history) {
                // O Livewire guardou o documento da página de trás mesmo com o Voltar cancelado: sem recarregar, o go(-1) só restaura a rolagem e deixa o editor na tela.
                win.addEventListener('popstate', () => win.location.reload(), { once: true });
                win.history.go(-1);
            } else {
                win.Alpine.navigate(url);
            }
        },

        /** Continuar editando: devolve se havia saída pendente (o `close` do diálogo chama de novo depois do botão). */
        stay() {
            const had = pending !== null;

            pending = null;
            pressed = null;

            return had;
        },
    };
}
