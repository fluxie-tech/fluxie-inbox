import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Botão "Mencionar" do compositor: em nota, põe um "@" no cursor e abre a lista de colegas que o "@" digitado já abre.
const factories = {};
let initHandler;

const originalDocument = globalThis.document;
const originalWindow = globalThis.window;

globalThis.document = { addEventListener: (event, handler) => { initHandler = handler; }, querySelector: () => null };
globalThis.window = { localStorage: { getItem: () => null, setItem() {}, removeItem() {} }, Alpine: { data: (name, factory) => { factories[name] = factory; } } };

await import('../../resources/js/composer-mode.js');
initHandler();

after(() => {
    for (const [nome, original] of [['document', originalDocument], ['window', originalWindow]]) {
        if (original === undefined) delete globalThis[nome];
        else globalThis[nome] = original;
    }
});

const people = [{ id: 1, name: 'Ana' }, { id: 2, name: 'Bruno' }];

// Campo com cursor e seleção, como um textarea.
const mount = (noteOnly, value, start, end) => {
    const field = {
        value,
        selectionStart: start,
        selectionEnd: end,
        focus() {},
        dispatchEvent() {},
        setSelectionRange(from, to) { this.selectionStart = from; this.selectionEnd = to; },
    };
    const composer = factories.composerMode({ draft: '', attachments: [], mentionable: () => Promise.resolve(people) }, 1, 2, noteOnly);

    composer.$el = { querySelector: () => field };
    composer.$nextTick = (fn) => fn();
    composer.$dispatch = () => {};
    composer.init();
    field.value = value;
    field.selectionStart = start;
    field.selectionEnd = end;

    return { composer, field };
};

const cenarios = [
    ['campo vazio', '', 0, 0, '@', 1],
    ['cursor no meio, antes de um espaço', 'Oi tchau', 3, 3, 'Oi @tchau', 4],
    ['seleção é substituída', 'Oi Maria', 3, 8, 'Oi @', 4],
    ['cursor colado numa palavra ganha um espaço antes', 'Oi', 2, 2, 'Oi @', 4],
];

for (const [nome, value, start, end, esperado, caret] of cenarios) {
    test(`Mencionar em nota: ${nome}`, async () => {
        const { composer, field } = mount(true, value, start, end);

        await composer.mention();

        assert.equal(field.value, esperado);
        assert.equal(field.selectionStart, caret);
        assert.equal(composer.mentionOpen, true);
        assert.deepEqual(composer.mentionItems.map((p) => p.name), ['Ana', 'Bruno']);
    });
}

test('Mencionar com a lista aberta fecha a lista e deixa o texto como está', async () => {
    const { composer, field } = mount(true, '', 0, 0);

    await composer.mention();
    await composer.mention();

    assert.equal(composer.mentionOpen, false);
    assert.equal(field.value, '@');
});

test('Mencionar em resposta não escreve nada e não abre a lista', async () => {
    const { composer, field } = mount(false, 'Olá', 3, 3);

    await composer.mention();

    assert.equal(field.value, 'Olá');
    assert.equal(composer.mentionOpen, false);
});
