import assert from 'node:assert/strict';
import test from 'node:test';
import { installTipMode } from '../../resources/js/install-tip.js';

test('Safari do iPhone numa aba mostra a instrução', () => {
    assert.equal(installTipMode({ iosStandalone: false, displayStandalone: false, canPrompt: false }), 'ios');
});

test('Chrome que ofereceu a instalação mostra o botão', () => {
    assert.equal(installTipMode({ iosStandalone: undefined, displayStandalone: false, canPrompt: true }), 'prompt');
});

test('já instalado não mostra nada, no iPhone e no Android', () => {
    assert.equal(installTipMode({ iosStandalone: true, displayStandalone: false, canPrompt: false }), null);
    assert.equal(installTipMode({ iosStandalone: undefined, displayStandalone: true, canPrompt: true }), null);
});

test('navegador sem como instalar não mostra nada', () => {
    assert.equal(installTipMode({ iosStandalone: undefined, displayStandalone: false, canPrompt: false }), null);
});
