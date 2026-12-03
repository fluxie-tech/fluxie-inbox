import test from 'node:test';
import assert from 'node:assert/strict';
import { decideReload, RELOAD_COOLDOWN_MS } from '../../resources/js/asset-version.js';

const base = { pageVersion: 'aaa', serverVersion: 'bbb', lastReloadAt: null, now: 1_000_000 };

test('sem versão na página ou no servidor não recarrega', () => {
    for (const empty of [null, undefined, '']) {
        assert.equal(decideReload({ ...base, pageVersion: empty }), false);
        assert.equal(decideReload({ ...base, serverVersion: empty }), false);
    }
});

test('versões iguais não recarregam', () => {
    assert.equal(decideReload({ ...base, serverVersion: 'aaa' }), false);
});

test('versões diferentes sem recarga anterior recarregam', () => {
    assert.equal(decideReload(base), true);
});

test('versões diferentes respeitam o intervalo de 60s desde a última recarga', () => {
    assert.equal(RELOAD_COOLDOWN_MS, 60000);
    assert.equal(decideReload({ ...base, lastReloadAt: base.now - 59999 }), false);
    assert.equal(decideReload({ ...base, lastReloadAt: base.now - 60000 }), true);
});
