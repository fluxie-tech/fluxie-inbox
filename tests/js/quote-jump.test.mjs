import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Clicar na citação destaca a bolha original por um instante e a devolve como estava (sem tirar o que ela já tinha).
let onClick;
let timeouts = [];
const originals = { document: globalThis.document, setTimeout: globalThis.setTimeout };
let bolha;

globalThis.document = {
    addEventListener: (event, handler) => { if (event === 'click') onClick = handler; },
    getElementById: (id) => (id === 'message-9' ? bolha : null),
};
globalThis.setTimeout = (callback) => { timeouts.push(callback); };

await import('../../resources/js/quote-jump.js');

after(() => {
    for (const [nome, original] of Object.entries(originals)) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const bolhaCom = (classes) => {
    const set = new Set(classes);
    return {
        set,
        scrollIntoView: () => {},
        classList: { add: (...c) => c.forEach((x) => set.add(x)), remove: (...c) => c.forEach((x) => set.delete(x)), contains: (c) => set.has(c) },
    };
};

const clicar = () => {
    timeouts = [];
    onClick({ target: { closest: () => ({ dataset: { quoteTarget: '9' } }) } });
    timeouts.forEach((callback) => callback());
};

test('bolha sem rounded-xl volta à lista de classes original', () => {
    bolha = bolhaCom(['p-2']);

    clicar();

    assert.deepEqual([...bolha.set].sort(), ['p-2']);
});

test('bolha que já tinha rounded-xl não o perde no fim do destaque', () => {
    bolha = bolhaCom(['rounded-xl', 'p-2']);

    clicar();

    assert.deepEqual([...bolha.set].sort(), ['p-2', 'rounded-xl']);
});

test('dois cliques na mesma bolha antes do fim do destaque a devolvem às classes originais', () => {
    bolha = bolhaCom(['p-2']);
    timeouts = [];

    onClick({ target: { closest: () => ({ dataset: { quoteTarget: '9' } }) } });
    onClick({ target: { closest: () => ({ dataset: { quoteTarget: '9' } }) } });
    timeouts.forEach((callback) => callback());

    assert.deepEqual([...bolha.set].sort(), ['p-2']);
});
