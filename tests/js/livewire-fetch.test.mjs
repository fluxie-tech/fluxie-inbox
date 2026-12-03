import test from 'node:test';
import assert from 'node:assert/strict';

import { guardLivewireFetch } from '../../resources/js/livewire-fetch.js';

const lw = { headers: { 'X-Livewire': '1' } };

function fake({ status = 200, headers = {}, text, redirected = false, url = '' } = {}) {
    const r = { ok: status < 400, status, statusText: '', headers: new Headers(headers), redirected, url, calls: 0 };
    r.text = async () => { r.calls++; return text(); };
    return r;
}

test('corpo cortado de update do Livewire vira rejeição', async () => {
    const r = fake({ text: () => { throw new TypeError('network error'); } });
    const guarded = guardLivewireFetch(async () => r);
    await assert.rejects(guarded('/livewire/update', lw));
});

test('corpo lido chega igual', async () => {
    const guarded = guardLivewireFetch(async () => fake({ text: () => '{"a":1}' }));
    const r = await guarded('/livewire/update', lw);
    assert.equal(r.status, 200);
    assert.equal(await r.text(), '{"a":1}');
});

test('stream não é lido', async () => {
    const original = fake({ headers: { 'X-Livewire-Stream': '1' }, text: () => 'x' });
    const r = await guardLivewireFetch(async () => original)('/livewire/update', lw);
    assert.equal(r, original);
    assert.equal(original.calls, 0);
});

test('pedido que não é do Livewire passa direto', async () => {
    const original = fake({ text: () => 'x' });
    const r = await guardLivewireFetch(async () => original)('/outro', {});
    assert.equal(r, original);
    assert.equal(original.calls, 0);
});

test('fetch que rejeita continua rejeitando', async () => {
    const guarded = guardLivewireFetch(async () => { throw new TypeError('offline'); });
    await assert.rejects(guarded('/livewire/update', lw));
});

test('redirect do update continua visível', async () => {
    const original = fake({ text: () => '', redirected: true, url: 'https://x/login' });
    const r = await guardLivewireFetch(async () => original)('/livewire/update', lw);
    assert.equal(r.redirected, true);
    assert.equal(r.url, 'https://x/login');
});

test('status sem corpo (204) não lança', async () => {
    const guarded = guardLivewireFetch(async () => fake({ status: 204, text: () => '' }));
    const r = await guarded('/livewire/update', lw);
    assert.equal(r.status, 204);
});

test('cabeçalho em Headers também é reconhecido', async () => {
    const r = fake({ text: () => { throw new TypeError('cut'); } });
    const guarded = guardLivewireFetch(async () => r);
    await assert.rejects(guarded('/livewire/update', { headers: new Headers({ 'X-Livewire': '1' }) }));
});
