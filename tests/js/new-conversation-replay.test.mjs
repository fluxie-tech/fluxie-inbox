import assert from 'node:assert/strict';
import test from 'node:test';
import { remember, take } from '../../resources/js/new-conversation-replay.js';

test('pedido feito antes da carga é guardado com o contato e entregue uma vez', () => {
    remember(true, { contactId: 7 });

    assert.deepEqual(take(), { contactId: 7, phone: null });
    assert.equal(take(), null);
});

test('"Nova conversa" sem contato guarda contactId nulo', () => {
    remember(true, {});

    assert.deepEqual(take(), { contactId: null, phone: null });
});

test('com a janela já carregada nada é guardado', () => {
    remember(false, { contactId: 7 });

    assert.equal(take(), null);
});

test('o telefone vindo da paleta também é guardado', () => {
    remember(true, { phone: '(16) 99752-4950' });

    assert.deepEqual(take(), { contactId: null, phone: '(16) 99752-4950' });
});
