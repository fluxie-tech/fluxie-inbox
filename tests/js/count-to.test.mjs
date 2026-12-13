import test from 'node:test';
import assert from 'node:assert/strict';
import { parseValue, createCounter } from '../../resources/js/count-to.js';
import { tokenMs } from '../../resources/js/motion.js';

// raf falso: guarda o próximo passo e o teste o chama com o relógio que quiser.
function setup({ reduced = false, duration = 320 } = {}) {
    const writes = [];
    let pending = null;
    const counter = createCounter({
        write: (text) => writes.push(text),
        raf: (fn) => { pending = fn; return 1; },
        cancel: () => { pending = null; },
        reduced: () => reduced,
        duration: () => duration,
    });
    const tick = (now) => { const fn = pending; pending = null; fn?.(now); };

    return { counter, writes, tick, running: () => pending !== null };
}

for (const [text, expected] of [
    ['1.234', { prefix: '', value: 1234, decimals: 0, suffix: '' }],
    ['87,5%', { prefix: '', value: 87.5, decimals: 1, suffix: '%' }],
    ['99+', { prefix: '', value: 99, decimals: 0, suffix: '' }],
    ['9+', { prefix: '', value: 9, decimals: 0, suffix: '' }],
    ['4 min', { prefix: '', value: 4, decimals: 0, suffix: ' min' }],
    ['—', null],
    ['3 min 12 s', null],
    ['', null],
]) {
    test('parseValue lê "' + text + '"', () => {
        const parsed = parseValue(text);
        assert.deepEqual(parsed && { prefix: parsed.prefix, value: parsed.value, decimals: parsed.decimals, suffix: parsed.suffix }, expected);
    });
}

for (const [from, to, end] of [
    ['0', '100', '100'],
    ['10', '20', '20'],
    ['1.000', '2.000', '2.000'],
    ['80,0%', '90,0%', '90,0%'],
    ['5', '99+', '99+'],
    ['99+', '5', '5'],
]) {
    test('conta de ' + from + ' até ' + to + ' e termina no texto exato', () => {
        const { counter, writes, tick } = setup();
        counter.set(from);
        writes.length = 0;
        counter.set(to);
        tick(0);
        tick(160); // ease-out passa da metade; confere só que está entre os dois e termina exato
        const middle = writes.at(-1);
        assert.notEqual(middle, from);
        assert.notEqual(middle, to);
        tick(320);
        assert.equal(writes.at(-1), end);
    });
}

test('no meio do caminho o valor é o do ease-out, entre o início e o fim', () => {
    const { counter, writes, tick } = setup();
    counter.set('0');
    counter.set('100');
    tick(0);
    tick(160);
    assert.equal(writes.at(-1), '88'); // 1 - (1 - 0,5)^3 = 0,875
});

test('retarget: valor novo no meio parte do valor que aparece, não do antigo', () => {
    const { counter, writes, tick } = setup();
    counter.set('0');
    counter.set('100');
    tick(0);
    tick(160); // mostra 88
    counter.set('0');
    tick(200);
    tick(200 + 160);
    const shown = Number(writes.at(-1));
    assert.ok(shown < 88 && shown > 0, 'esperava entre 0 e 88, veio ' + shown);
    tick(200 + 320);
    assert.equal(writes.at(-1), '0');
});

for (const [from, to] of [
    ['—', '12'],
    ['12', '—'],
    ['3 min 12 s', '4 min 1 s'],
    ['59 s', '1 min'],
    ['10', '10%'],
    ['12', 'Olá'],
]) {
    test('troca seco de "' + from + '" para "' + to + '" (não dá para contar)', () => {
        const { counter, writes, running } = setup();
        counter.set(from);
        writes.length = 0;
        counter.set(to);
        assert.deepEqual(writes, [to]);
        assert.equal(running(), false);
    });
}

test('reduced-motion troca seco', () => {
    const { counter, writes, running } = setup({ reduced: true });
    counter.set('10');
    counter.set('20');
    assert.deepEqual(writes, ['10', '20']);
    assert.equal(running(), false);
});

test('o mesmo valor de novo não reinicia a contagem', () => {
    const { counter, writes, tick } = setup();
    counter.set('0');
    counter.set('100');
    tick(0);
    tick(100);
    const before = writes.length;
    counter.set('100');
    assert.equal(writes.length, before);
});

test('durante a contagem a cadeia de dígitos nunca passa do valor final', () => {
    const { counter, writes, tick } = setup();
    counter.set('1.000');
    counter.set('1.234');
    for (let now = 0; now <= 320; now += 16) tick(now);
    for (const text of writes) {
        const n = Number(text.replace('.', ''));
        assert.ok(n >= 1000 && n <= 1234, text);
    }
});

for (const [raw, ms] of [['320ms', 320], ['0.32s', 320], [' 200ms ', 200], ['', 320], ['abc', 320]]) {
    test('tokenMs lê "' + raw + '"', () => {
        assert.equal(tokenMs(raw, 320), ms);
    });
}
