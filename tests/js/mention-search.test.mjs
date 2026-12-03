import assert from 'node:assert/strict';
import test from 'node:test';
import { applyMention, filterMentions, idsStillMentioned, mentionQuery } from '../../resources/js/mention-search.js';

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

test('idsStillMentioned: só quem ainda tem @Nome no texto, sem repetir', () => {
    const chosen = [people[0], people[1], people[0], people[2]];

    assert.deepEqual(idsStillMentioned('oi @Maria Silva e @João', chosen), [1, 2]);
    assert.deepEqual(idsStillMentioned('oi @Ana Maria', chosen), [3]);
    assert.deepEqual(idsStillMentioned('oi @Maria', chosen), []);
    assert.deepEqual(idsStillMentioned('oi @JoãoPedro', chosen), []);
});
