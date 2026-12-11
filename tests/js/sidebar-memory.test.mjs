import test from 'node:test';
import assert from 'node:assert/strict';

import { readFileSync } from 'node:fs';
import vm from 'node:vm';

// Script clássico de public/js (roda no <head>, antes do flux.js); no node expõe as funções puras por module.exports.
const sandbox = { module: { exports: {} } };
vm.runInNewContext(readFileSync(new URL('../../public/js/sidebar-memory.js', import.meta.url), 'utf8'), sandbox);
const { wantsCollapsed, primeSidebar, rememberSidebar } = sandbox.module.exports;

const fakeStorage = () => {
    const map = new Map();

    return { map, getItem: (k) => (map.has(k) ? map.get(k) : null), setItem: (k, v) => map.set(k, String(v)) };
};
const blocked = { getItem() { throw new Error('SecurityError'); }, setItem() { throw new Error('SecurityError'); } };

test('sem escolha guardada o trilho vale só no Inbox', () => {
    assert.equal(wantsCollapsed(null, '/inbox'), true);
    assert.equal(wantsCollapsed(null, '/contatos'), false);
    assert.equal(wantsCollapsed(null, '/configuracoes/usuarios'), false);
});

test('a escolha guardada vale em qualquer tela, inclusive no Inbox', () => {
    assert.equal(wantsCollapsed('0', '/inbox'), false);
    assert.equal(wantsCollapsed('1', '/contatos'), true);
});

test('primeSidebar escreve no Flux o que a tela pede', () => {
    const storage = fakeStorage();

    assert.equal(primeSidebar(storage, '/inbox'), true);
    assert.equal(storage.map.get('flux-sidebar-collapsed-desktop'), 'true');

    rememberSidebar(storage, false);
    assert.equal(storage.map.get('fluxie:sidebar'), '0');
    assert.equal(primeSidebar(storage, '/inbox'), false);
    assert.equal(storage.map.get('flux-sidebar-collapsed-desktop'), 'false');
});

test('o valor que o Flux escreveu sozinho não vira escolha da pessoa', () => {
    const storage = fakeStorage();
    primeSidebar(storage, '/contatos');

    assert.equal(storage.map.has('fluxie:sidebar'), false);
    assert.equal(primeSidebar(storage, '/inbox'), true);
});

test('storage bloqueado devolve o padrão e não lança', () => {
    assert.equal(primeSidebar(blocked, '/inbox'), true);
    assert.equal(primeSidebar(blocked, '/contatos'), false);
    assert.doesNotThrow(() => rememberSidebar(blocked, true));
});
