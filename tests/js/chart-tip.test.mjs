import assert from 'node:assert/strict';
import { test } from 'node:test';

// O componente se registra no `alpine:init`; aqui o evento é disparado à mão com um Alpine de mentira.
let factory;
globalThis.window = { Alpine: { data: (name, fn) => { if (name === 'chartTip') factory = fn; } } };
globalThis.document = { addEventListener: (name, fn) => { if (name === 'alpine:init') fn(); } };
await import('../../resources/js/chart-tip.js');

const eventoEsc = () => ({ defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } });

test('Esc fecha a dica aberta só pelo mouse e consome a tecla', () => {
    const tip = factory();
    tip.show();
    const event = eventoEsc();

    tip.escape(event);

    assert.equal(tip.tip, false);
    assert.equal(event.defaultPrevented, true);
});

test('Esc com a dica fechada não consome a tecla (segue para outros controles)', () => {
    const tip = factory();
    const event = eventoEsc();

    tip.escape(event);

    assert.equal(event.defaultPrevented, false);
});
