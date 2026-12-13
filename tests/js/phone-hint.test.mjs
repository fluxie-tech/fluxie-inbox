import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { phoneHint } from '../../resources/js/phone-hint.js';

// A mesma fixture é lida por tests/Unit/PhoneFormatTest.php: o veredito daqui tem de bater com PhoneFormat::toWaId.
const samples = JSON.parse(readFileSync(new URL('./fixtures/phone-samples.json', import.meta.url), 'utf8'));

for (const { input, waId, state, shown } of samples) {
    test(`telefone ${JSON.stringify(input)} é ${state}`, () => {
        const hint = phoneHint(input);
        assert.equal(hint.state, state);
        assert.equal(hint.state === 'valid', waId !== null);
        assert.equal(hint.shown, shown);
        if (state === 'valid') assert.ok(hint.text.endsWith(shown));
        else if (state === 'empty') assert.equal(hint.text, '');
        else assert.notEqual(hint.text, '');
    });
}
