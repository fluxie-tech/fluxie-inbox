import assert from 'node:assert/strict';
import test from 'node:test';
import { applyMention, filterMentions, mentionAt, mentionQuery, resolveMentions } from '../../resources/js/mention-search.js';

const people = [{ id: 1, name: 'Maria Silva' }, { id: 2, name: 'João' }, { id: 3, name: 'Ana Maria' }, { id: 4, name: 'Mário' }];

test('mentionQuery: acha o @ antes do cursor, no início ou depois de espaço, e ignora e-mail', () => {
    assert.deepEqual(mentionQuery('oi @ma', 6), { start: 3, query: 'ma' });
    assert.deepEqual(mentionQuery('@', 1), { start: 0, query: '' });
    assert.deepEqual(mentionQuery('oi\n@jo', 6), { start: 3, query: 'jo' });
    assert.equal(mentionQuery('fala maria@empresa', 18), null);
    assert.equal(mentionQuery('sem arroba', 10), null);
});

test('mentionQuery: o nome com espaço continua filtrando', () => {
    assert.deepEqual(mentionQuery('@maria s', 8), { start: 0, query: 'maria s' });
});

test('filterMentions: sem acento e sem caixa, começo do nome primeiro, no máximo 6', () => {
    assert.deepEqual(filterMentions(people, 'mar').map((p) => p.id), [1, 4, 3]);
    assert.deepEqual(filterMentions(people, 'joao').map((p) => p.id), [2]);
    assert.deepEqual(filterMentions(people, 'zzz'), []);
    assert.equal(filterMentions(Array.from({ length: 9 }, (_, i) => ({ id: i, name: `Ana ${i}` })), '').length, 6);
});

test('applyMention: troca o trecho @consulta por @Nome e um espaço, com o cursor depois', () => {
    assert.deepEqual(applyMention('oi @ma', 6, { start: 3, query: 'ma' }, people[0]), { value: 'oi @Maria Silva ', caret: 16 });
    assert.deepEqual(applyMention('oi @ma fim', 6, { start: 3, query: 'ma' }, people[3]), { value: 'oi @Mário  fim', caret: 10 });
});

test('mentionAt: só vale se o cursor ainda está no mesmo @consulta', () => {
    assert.deepEqual(mentionAt('oi @ma', 6, 3), { start: 3, query: 'ma' });
    assert.equal(mentionAt('oi @ma', 0, 3), null);
    assert.equal(mentionAt('@a oi @ma', 9, 0), null);
    assert.equal(mentionAt('oi', 2, 3), null);
});

const ana = [{ id: 1, name: 'Ana' }, { id: 2, name: 'Ana Paula' }, { id: 3, name: 'João' }, { id: 4, name: 'João' }];

test('resolveMentions: escolhido com @Nome no texto vale; apagado o @Nome, some', () => {
    assert.deepEqual(resolveMentions('oi @Ana', ana, [ana[0]]), [1]);
    assert.deepEqual(resolveMentions('oi Ana', ana, [ana[0]]), []);
    assert.deepEqual(resolveMentions('oi @JoãoPedro', ana, [ana[2]]), []);
});

test('resolveMentions: @Nome digitado que bate com uma pessoa só avisa; homônimo sem escolha fica sem id', () => {
    assert.deepEqual(resolveMentions('oi @Ana', ana, []), [1]);
    assert.deepEqual(resolveMentions('oi @João', ana, []), []);
    assert.deepEqual(resolveMentions('oi @João', ana, [ana[3]]), [4]);
});

test('resolveMentions: homônimos, valem os últimos escolhidos, um por ocorrência do nome', () => {
    assert.deepEqual(resolveMentions('oi @João', ana, [ana[2], ana[3]]), [4]);
    assert.deepEqual(resolveMentions('@João e @João', ana, [ana[2], ana[3]]), [3, 4]);
});

test('resolveMentions: nome igual a propriedade do objeto resolve o id; menos escolhidos que ocorrências', () => {
    const odd = [{ id: 9, name: 'constructor' }, { id: 8, name: '__proto__' }];
    assert.deepEqual(resolveMentions('oi @constructor', odd, [odd[0]]), [9]);
    assert.deepEqual(resolveMentions('oi @__proto__', odd, [odd[1]]), [8]);
    assert.deepEqual(resolveMentions('@João e @João', ana, [ana[3]]), [4]);
});

test('resolveMentions: Ana e Ana Paula, o nome mais longo ganha, sem repetir', () => {
    assert.deepEqual(resolveMentions('@Ana Paula e @Ana e @Ana', ana, []), [2, 1]);
    assert.deepEqual(resolveMentions('@Ana Paula', ana, [ana[0]]), [2]);
});

test('resolveMentions: @ no meio de palavra (e-mail) não menciona', () => {
    assert.deepEqual(resolveMentions('fulano@Ana.com', ana, []), []);
    assert.deepEqual(resolveMentions('oi (@Ana)', ana, []), [1]);
    assert.deepEqual(resolveMentions('@Ana oi', ana, []), [1]);
});
