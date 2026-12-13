import assert from 'node:assert/strict';
import { mock, test } from 'node:test';

let factory;
globalThis.window = { Alpine: { data: (name, f) => { factory = f; } } };
globalThis.document = { addEventListener: (name, cb) => { if (name === 'alpine:init') cb(); } };
await import('../../resources/js/phone-hint.js');

function setup() {
    const listeners = {};
    const input = { value: '', addEventListener: (type, cb) => { listeners[type] = cb; }, removeEventListener() {} };
    globalThis.document.getElementById = () => input;
    const hint = factory();
    hint.$el = { dataset: { for: 'phone', hasError: 'false' } };
    hint.$nextTick = (cb) => cb();
    hint.init();
    const type = (value) => { input.value = value; listeners.input({ type: 'input' }); };
    const leave = () => listeners.blur({ type: 'blur' });
    return { hint, type, leave };
}

// O leitor de tela tem de ouvir o texto que fica visível, não o do primeiro "valid" (8 dígitos) nem o de cada tecla.
test('phoneHint: o anúncio acompanha o texto visível depois de parar de digitar', async (t) => {
    t.after(() => mock.timers.reset());
    for (const [digits, visible] of [['16999999999', 'Vai como (16) 99999-9999'], ['+14155550100', 'Vai como +14155550100']]) {
        mock.timers.enable({ apis: ['setTimeout'] });
        const { hint, type } = setup();

        for (let i = 1; i <= digits.length; i++) {
            type(digits.slice(0, i));
            mock.timers.tick(100);
        }
        assert.notEqual(hint.announced, visible);
        assert.equal(hint.text, visible);

        mock.timers.tick(800);
        assert.equal(hint.announced, visible);
        mock.timers.reset();
    }
});

test('phoneHint: sair do campo anuncia na hora o texto visível', (t) => {
    t.after(() => mock.timers.reset());
    mock.timers.enable({ apis: ['setTimeout'] });
    const { hint, type, leave } = setup();

    type('16999999999');
    leave();

    assert.equal(hint.announced, 'Vai como (16) 99999-9999');
});

test('phoneHint: estado que não é "valid" se anuncia na hora, quando o estado muda', (t) => {
    t.after(() => mock.timers.reset());
    mock.timers.enable({ apis: ['setTimeout'] });
    const { hint, type } = setup();

    type('123');

    assert.equal(hint.announced, 'Faltam dígitos: informe o DDD e o número.');
});

// Campo esvaziado: o role="status" cala junto com o texto visível, venha o campo de um estado incompleto ou válido.
test('phoneHint: apagar o campo todo esvazia o anúncio junto com o texto visível', (t) => {
    t.after(() => mock.timers.reset());
    for (const typed of ['123', '16999999999']) {
        mock.timers.enable({ apis: ['setTimeout'] });
        const { hint, type } = setup();

        type(typed);
        mock.timers.tick(800);
        assert.notEqual(hint.announced, '');

        type('');
        assert.equal(hint.text, '');
        assert.equal(hint.announced, '');
        mock.timers.reset();
    }
});
