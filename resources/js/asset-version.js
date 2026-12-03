// Aba velha que reconecta depois de um deploy guarda o JS antigo e recebe HTML novo no morph (erro do Alpine, tela congelada).
// Compara a versão da página (meta `app-version`, lida uma vez) com a do cabeçalho `X-App-Version` e recarrega ANTES do morph.
// O rascunho do compositor já está no `localStorage` a cada digitação (`remember` em composer-mode.js), então sobrevive ao reload.

import { markReloadingForVersion } from './reload-marker.js';

export const RELOAD_COOLDOWN_MS = 60000;

/** Recarrega só com as duas versões conhecidas e diferentes, e fora do intervalo da última recarga (evita laço se o servidor seguir diferente). */
export function decideReload({ pageVersion, serverVersion, lastReloadAt, now }) {
    if (!pageVersion || !serverVersion || pageVersion === serverVersion) {
        return false;
    }

    return lastReloadAt === null || lastReloadAt === undefined || now - lastReloadAt >= RELOAD_COOLDOWN_MS;
}

if (typeof document !== 'undefined') {
    const KEY = 'fluxie-asset-reload';
    const metaVersion = (root) => root.querySelector('meta[name="app-version"]')?.content ?? null;
    const pageVersion = metaVersion(document);

    const reloadIfStale = (serverVersion) => {
        let lastReloadAt = null;

        try {
            lastReloadAt = Number(window.sessionStorage.getItem(KEY)) || null;
        } catch {
            // armazenamento bloqueado: sem o intervalo
        }

        if (!decideReload({ pageVersion, serverVersion, lastReloadAt, now: Date.now() })) {
            return false;
        }

        try {
            window.sessionStorage.setItem(KEY, String(Date.now()));
        } catch {
            // idem
        }

        markReloadingForVersion();
        window.location.reload();

        return true;
    };

    document.addEventListener('livewire:init', () => {
        window.Livewire.interceptRequest(({ request, onResponse }) => {
            onResponse(({ response }) => {
                if (reloadIfStale(response.headers.get('X-App-Version'))) {
                    request.cancel(); // o morph da resposta nova não é aplicado
                }
            });
        });
    });

    // O wire:navigate não expõe a resposta (só `navigate.request`, antes do fetch): confere a meta da página recém-trocada.
    document.addEventListener('livewire:navigated', () => reloadIfStale(metaVersion(document)));
}
