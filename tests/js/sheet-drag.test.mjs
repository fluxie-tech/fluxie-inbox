import assert from 'node:assert/strict';
import { test } from 'node:test';

// Arrastar a folha para baixo: a regra que decide entre fechar e voltar, e o fechamento que respeita o Esc (texto digitado).
const { dragOutcome, requestClose } = await import('../../resources/js/sheet-drag.js');

for (const [nome, gesto, esperado] of [
    ['passou de 25 % da altura, devagar, fecha', { distance: 200, height: 700, elapsed: 2000 }, 'close'],
    ['exatamente 25 % da altura fecha', { distance: 175, height: 700, elapsed: 2000 }, 'close'],
    ['quase 25 % da altura, devagar, volta', { distance: 174, height: 700, elapsed: 2000 }, 'back'],
    ['curto mas rápido (gesto de arremesso) fecha', { distance: 60, height: 700, elapsed: 80 }, 'close'],
    ['rápido demais para ser intencional, mas curtíssimo, volta', { distance: 20, height: 700, elapsed: 20 }, 'back'],
    ['curto e lento volta', { distance: 60, height: 700, elapsed: 600 }, 'back'],
    ['arrastou para cima volta', { distance: -120, height: 700, elapsed: 100 }, 'back'],
    ['sem movimento volta', { distance: 0, height: 700, elapsed: 100 }, 'back'],
    ['tempo zero não divide por zero', { distance: 60, height: 700, elapsed: 0 }, 'close'],
]) {
    test(`dragOutcome: ${nome}`, () => {
        assert.equal(dragOutcome(gesto), esperado);
    });
}

const fakeDialog = (onCancel) => {
    const target = new EventTarget();
    target.closed = false;
    target.close = () => { target.closed = true; };
    if (onCancel) target.addEventListener('cancel', onCancel);

    return target;
};

for (const [nome, onCancel, fecha] of [
    ['sem ninguém impedir, dispara o cancel do Esc e fecha', undefined, true],
    ['com texto digitado (o cancel é barrado), não fecha', (event) => event.preventDefault(), false],
]) {
    test(`requestClose: ${nome}`, () => {
        const dialog = fakeDialog(onCancel);

        assert.equal(requestClose(dialog), fecha);
        assert.equal(dialog.closed, fecha);
    });
}
