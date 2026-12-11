// Menu lateral: trilho (64 px) por padrão no Inbox, expandido nas outras telas, e a escolha da pessoa vale em todas (`localStorage`,
// `fluxie:sidebar` = '1' recolhido, '0' expandido; só a pessoa grava). O Flux guarda o recolhido em `flux-sidebar-collapsed-desktop` e o
// lê ao montar o menu: antes de cada tela (carga ou `wire:navigate`) escrevemos lá o valor certo, sem o menu "pular". Sem storage vale o padrão.
// Script clássico no <head> (fora do Vite) de propósito: módulo só roda depois do flux.js, que monta o menu antes; o CSP não aceita script inline.
(function () {
    var OWN = 'fluxie:sidebar';
    var FLUX = 'flux-sidebar-collapsed-desktop';

    function wantsCollapsed(choice, pathname) {
        return choice === '1' ? true : choice === '0' ? false : pathname === '/inbox';
    }

    function read(storage, key) {
        try {
            return storage.getItem(key);
        } catch (e) {
            return null;
        }
    }

    function write(storage, key, value) {
        try {
            storage.setItem(key, value);
        } catch (e) {
            // storage bloqueado: vale só nesta página
        }
    }

    function primeSidebar(storage, pathname) {
        var collapsed = wantsCollapsed(read(storage, OWN), pathname);
        write(storage, FLUX, JSON.stringify(collapsed));

        return collapsed;
    }

    function rememberSidebar(storage, collapsed) {
        write(storage, OWN, collapsed ? '1' : '0');
    }

    if (typeof module !== 'undefined') {
        module.exports = { wantsCollapsed: wantsCollapsed, primeSidebar: primeSidebar, rememberSidebar: rememberSidebar };
    }

    // Sem `document` (teste no node) só as funções puras existem.
    if (typeof document === 'undefined') return;

    // Em navegador restrito até ler `window.localStorage` lança; `undefined` cai no catch de read/write.
    function storage() {
        try {
            return window.localStorage;
        } catch (e) {
            return undefined;
        }
    }

    var current = primeSidebar(storage(), location.pathname);

    document.addEventListener('livewire:navigate', function (event) {
        current = primeSidebar(storage(), new URL(event.detail.url, location.href).pathname);
    });

    // O que muda depois disso, no menu de desktop, foi a pessoa (o Flux só aplica o que escrevemos).
    new MutationObserver(function (records) {
        records.forEach(function (record) {
            var target = record.target;
            if (!target.matches || !target.matches('[data-flux-sidebar][data-flux-sidebar-on-desktop]')) return;

            var collapsed = target.hasAttribute('data-flux-sidebar-collapsed-desktop');
            if (collapsed === current) return;

            current = collapsed;
            rememberSidebar(storage(), collapsed);
        });
    }).observe(document.documentElement, { subtree: true, attributes: true, attributeFilter: ['data-flux-sidebar-collapsed-desktop'] });
})();
