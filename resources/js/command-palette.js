// Busca Ctrl+K (resources/views/livewire/search/palette.blade.php, num <dialog id="command-palette"> do layout). Ctrl+K / ⌘K e o botão
// `[data-palette-open]` abrem; ↑/↓ marcam o resultado (`data-active`), Enter o abre, Esc fecha (nativo do <dialog>). Os resultados vêm do servidor.

/** Próximo resultado marcado, circular; `current = -1` é "nenhum" e lista vazia não marca nada. */
export function stepActive(current, count, key) {
    if (count === 0) {
        return -1;
    }

    if (current < 0) {
        return key === 'ArrowUp' ? count - 1 : 0;
    }

    return (current + (key === 'ArrowUp' ? count - 1 : 1)) % count;
}

/** Ctrl+K ou ⌘K, sem Alt nem Shift. */
export function isShortcut(event) {
    return (event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && String(event.key).toLowerCase() === 'k';
}

/** A busca carrega depois da página (`defer`): sem o campo ainda na janela, `run` espera o conteúdo chegar e roda uma vez. */
export function afterContent(root, run, Watcher = MutationObserver) {
    if (root.querySelector('input[type="search"]')) {
        run();

        return;
    }

    const watcher = new Watcher(() => {
        if (root.querySelector('input[type="search"]')) {
            watcher.disconnect();
            run();
        }
    });

    watcher.observe(root, { childList: true, subtree: true });
}

/** O que a ação da paleta dispara na janela; `theme` não é evento (troca o tema direto) e nada mais é reconhecido. */
export function actionEvent(action, phone, ticketId) {
    if (action === 'claim' || action === 'close') {
        // O id do ticket do rótulo: o Inbox só age se a conversa aberta ainda é essa.
        return { name: 'ticket-shortcut', detail: ticketId ? { action, ticketId: Number(ticketId) } : { action } };
    }

    return action === 'new' ? { name: 'start-conversation', detail: phone ? { phone } : {} } : null;
}

/** Esc fecha a busca aberta de qualquer lugar da página, não só com o foco dentro dela. */
export function escapeCloses(open, key) {
    return open === true && key === 'Escape';
}

/** O rótulo do atalho na barra: ⌘K no Mac e no iOS, Ctrl K no resto. */
export function shortcutLabel(platform) {
    return /mac|iphone|ipad|ipod/i.test(String(platform ?? '')) ? '⌘K' : 'Ctrl K';
}

if (typeof document !== 'undefined') {
    const dialog = () => document.getElementById('command-palette');
    const options = (root) => [...root.querySelectorAll('[data-palette-option]')];

    // Enquanto uma busca nova não voltou do servidor, a lista na tela é a antiga: o Enter espera a resposta em vez de abrir o resultado velho.
    let pending = false;
    let enterQueued = false;

    const activate = (root) => {
        const items = options(root);
        const current = items.findIndex((item) => item.hasAttribute('data-active'));
        const target = items[current] ?? items[0];

        if (target) {
            target.click();
        }
    };

    const settle = () => {
        pending = false;

        const root = dialog();

        if (enterQueued && root?.open) {
            enterQueued = false;
            activate(root);
        }

        enterQueued = false;
    };

    document.addEventListener('livewire:init', () => {
        window.Livewire.hook('commit', ({ succeed, fail }) => {
            succeed(settle);
            fail(settle);
        });
    });

    // O primeiro resultado já vem marcado (é o que o Enter abre): refeito a cada atualização da lista pelo servidor.
    const markFirst = (root) => {
        const items = options(root);

        if (items.length === 0 || items.some((item) => item.hasAttribute('data-active'))) {
            return;
        }

        items[0].setAttribute('data-active', '');
        root.querySelector('input[type="search"]')?.setAttribute('aria-activedescendant', items[0].id);
    };

    // O <dialog> não persiste entre páginas (wire:navigate troca o body): reobserva quando a lista é outro nó.
    let observer = null;
    let observed = null;

    const watch = (root) => {
        const list = root.querySelector('[data-palette-list]');

        if (list && list !== observed) {
            observer?.disconnect();
            observed = list;
            // `data-active` também: um morph que só tira a marca (mesmos itens) refaz o destaque.
            observer = new MutationObserver(() => markFirst(root));
            observer.observe(list, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-active'] });
        }
    };

    // O nome do botão tem de conter o texto visível (WCAG 2.5.3): a dica muda para ⌘K no Mac, o rótulo acompanha.
    const applyHint = () => document.querySelectorAll('[data-palette-hint]').forEach((hint) => {
        hint.textContent = shortcutLabel(navigator.platform);
        hint.closest('[data-palette-open]')?.setAttribute('aria-label', `Buscar ${hint.textContent}`);
    });

    applyHint();
    document.addEventListener('livewire:navigated', applyHint);

    // O ticket aberto na tela vai ao servidor a cada abertura (a lista de ações depende dele) e a busca é refeita junto: a lista desenhada no carregamento
    // (`defer`) ou na abertura anterior não tem o ticket de agora. A store `openTicket` sobra de uma visita ao Inbox: só vale com o Inbox na página.
    const refresh = (root) => {
        const input = root.querySelector('input[type="search"]');
        const wire = window.Livewire?.find(root.querySelector('[wire\\:id]')?.getAttribute('wire:id'));

        if (!wire) {
            return;
        }

        input.value = '';
        pending = true;
        wire.$set('q', '', false);
        wire.$set('ticketId', document.querySelector('[data-open-ticket]') ? (window.Alpine.store('openTicket')?.confirmed ?? null) : null, false);
        wire.$refresh();
    };

    // O clique já fechou a busca; a ação ouve na janela (o Inbox, a janela Nova conversa) ou troca o tema.
    const fire = (trigger) => {
        const spec = actionEvent(trigger.dataset.paletteAction, trigger.dataset.phone, trigger.dataset.ticketId);

        if (spec) {
            document.dispatchEvent(new CustomEvent(spec.name, { bubbles: true, detail: spec.detail }));
        } else if (trigger.dataset.paletteAction === 'theme') {
            document.dispatchEvent(new Event('theme-reveal-center'));
            window.Flux.dark = !window.Flux.dark;
        }
    };

    const open = () => {
        const root = dialog();

        // Com qualquer outro diálogo aberto (confirmação, ficha em gaveta), o atalho não empilha a busca por cima.
        if (!root || root.open || document.querySelector('dialog[open]')) {
            return;
        }

        window.dispatchEvent(new Event('modal-open'));
        root.showModal();
        afterContent(root, () => {
            watch(root);
            refresh(root);
            markFirst(root);
            root.querySelector('input[type="search"]').focus();
        });
    };

    document.addEventListener('keydown', (event) => {
        if (isShortcut(event)) {
            event.preventDefault();
            open();

            return;
        }

        const root = dialog();

        // No campo de busca o Esc do navegador só limpa o texto; aqui ele sempre fecha, com o foco onde estiver.
        if (escapeCloses(root?.open, event.key)) {
            event.preventDefault();
            root.close();

            return;
        }

        if (!root?.open || !root.contains(event.target)) {
            return;
        }

        const items = options(root);
        const current = items.findIndex((item) => item.hasAttribute('data-active'));

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();

            const next = stepActive(current, items.length, event.key);

            const input = root.querySelector('input[type="search"]');

            items.forEach((item, index) => item.toggleAttribute('data-active', index === next));
            items[next]?.scrollIntoView({ block: 'nearest' });
            input?.setAttribute('aria-activedescendant', items[next]?.id ?? '');
        } else if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();

            if (pending) {
                enterQueued = true;
                // Rede de segurança: se nenhuma resposta chegar (conexão caída), não deixa o Enter preso para sempre.
                setTimeout(settle, 2000);
            } else {
                activate(root);
            }
        }
    });

    document.addEventListener('input', (event) => {
        if (dialog()?.contains(event.target)) {
            pending = true;
        }
    });

    document.addEventListener('click', (event) => {
        const root = dialog();

        if (event.target instanceof Element && event.target.closest('[data-palette-open]')) {
            open();
        } else if (root?.open && (event.target === root || event.target.closest?.('[data-palette-option]'))) {
            const trigger = event.target.closest?.('[data-palette-action]');

            root.close();

            if (trigger) {
                fire(trigger);
            }
        }
    });
}
