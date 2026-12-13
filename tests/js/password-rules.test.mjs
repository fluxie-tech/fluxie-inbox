import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { metRequirements } from '../../resources/js/password-rules.js';

const samples = JSON.parse(readFileSync(new URL('./fixtures/password-samples.json', import.meta.url), 'utf8'));
const rules = { min: 8, mixedCase: true, letters: true, numbers: true, symbols: true };

for (const { password, met } of samples) {
    test(`senha ${JSON.stringify(password)} atende ${met.join(', ') || 'nada'}`, () => {
        assert.deepEqual(metRequirements(password, rules).sort(), [...met].sort());
    });
}

test('só avalia os requisitos ligados e usa o mínimo informado', () => {
    assert.deepEqual(metRequirements('Abcdefgh1', { min: 12, numbers: true }), ['numbers']);
    assert.deepEqual(metRequirements('abcdefghijkl', { min: 12 }), ['min']);
});
