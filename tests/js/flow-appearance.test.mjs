import assert from 'node:assert/strict';
import test from 'node:test';
import { CATEGORIES, History, ICONS, arrange, categoryOf, clampToViewport, connectionPath, duplicate, blockNames, errorNodeIds, errorText, hasPositions, linkChoices, moveText, previewOf } from '../../resources/js/flow-editor/appearance.js';
import { BLOCKS } from '../../resources/js/flow-editor/nodes.js';

const lookups = { sectors: [{ id: 1, name: 'Vendas' }], tags: [{ id: 7, name: 'VIP' }] };

test('a condição por etiqueta oferece o campo da etiqueta só nesse tipo', () => {
    const fields = BLOCKS.condicao.fields;
    assert.ok(fields[0].options.some(([value]) => value === 'etiqueta'));
    assert.deepEqual(fields.find((f) => f.key === 'tag_id')?.when, { kind: 'etiqueta' });
});

test('todo bloco tem categoria e ícone existentes', () => {
    for (const [type, block] of Object.entries(BLOCKS)) {
        assert.ok(CATEGORIES[categoryOf(type)], type);
        assert.ok(ICONS[block.icon], type);
    }
    assert.equal(categoryOf('desconhecido'), 'acao');
});

test('prévia: textos, vazio e corte em 60', () => {
    assert.deepEqual(previewOf('mensagem', { texto: 'Olá' }, lookups), ['Olá']);
    assert.deepEqual(previewOf('mensagem', { texto: '  ' }, lookups), ['(sem texto)']);
    const long = previewOf('pergunta', { texto: 'a'.repeat(200) }, lookups)[0];
    assert.equal(long.length, 60);
    assert.ok(long.endsWith('…'));
    assert.deepEqual(previewOf('midia', {}, lookups), ['(sem texto)']);
});

test('prévia: menus, condição, esperar, salvar, início e fim', () => {
    assert.deepEqual(previewOf('menu_setores', {}, lookups), ['Lista os setores do menu']);
    assert.deepEqual(previewOf('menu', { opcoes: ['A', 'B'] }, lookups), ['1 - A', '2 - B']);
    assert.deepEqual(previewOf('menu', { opcoes: ['A', 'B', 'C', 'D', 'E'] }, lookups), ['1 - A', '2 - B', '+3']);
    assert.deepEqual(previewOf('condicao', { kind: 'horario' }, lookups), ['Dentro do horário?']);
    assert.deepEqual(previewOf('condicao', { kind: 'variavel', var: 'x', op: 'igual', valor: '1' }, lookups), ['x é igual a 1']);
    assert.deepEqual(previewOf('condicao', { kind: 'nome' }, lookups), ['O contato já tem nome?']);
    assert.deepEqual(previewOf('condicao', { kind: 'retorno' }, lookups), ['Já foi atendido antes?']);
    assert.deepEqual(previewOf('condicao', { kind: 'etiqueta', tag_id: 7 }, lookups), ['Tem a etiqueta VIP?']);
    assert.deepEqual(previewOf('condicao', { kind: 'etiqueta', tag_id: 99 }, lookups), ['Tem a etiqueta removida?']);
    assert.deepEqual(previewOf('nota', { texto: 'Pedido 10' }, lookups), ['Pedido 10']);
    assert.deepEqual(previewOf('esperar', { segundos: 4 }, lookups), ['Digitando por 4 s']);
    assert.deepEqual(previewOf('salvar_contato', { campo: 'name', variavel: 'resposta' }, lookups), ['name ← resposta']);
    assert.deepEqual(previewOf('inicio', {}, lookups), ['Começa aqui']);
    assert.deepEqual(previewOf('encerrar', {}, lookups), ['Encerra o ticket']);
});

test('prévia: setor e etiqueta, inclusive os que sumiram', () => {
    assert.deepEqual(previewOf('transferir', { setor_id: 1 }, lookups), ['Vendas']);
    assert.deepEqual(previewOf('transferir', { setor_id: null }, lookups), ['Setor do menu']);
    const withUsers = { ...lookups, users: [{ id: 5, name: 'Ana' }] };
    assert.deepEqual(previewOf('transferir', { setor_id: 1, atribuir_a: 5 }, withUsers), ['Vendas → Ana']);
    assert.deepEqual(previewOf('transferir', { setor_id: 1, atribuir_a: 99 }, withUsers), ['Vendas → pessoa removida']);
    assert.deepEqual(previewOf('transferir', { atribuir_a: 5 }, withUsers), ['Setor do menu → Ana']);
    assert.deepEqual(previewOf('transferir', { fila_geral: true, setor_id: 1 }, withUsers), ['Fila geral (sem setor)']);
    assert.deepEqual(previewOf('transferir', { fila_geral: true, atribuir_a: 5 }, withUsers), ['Fila geral (sem setor) → Ana']);
    assert.deepEqual(previewOf('transferir', { setor_id: 99 }, lookups), ['Setor removido']);
    assert.deepEqual(previewOf('etiquetar', { tag_id: 7 }, lookups), ['VIP']);
    assert.deepEqual(previewOf('etiquetar', { tag_id: 99 }, lookups), ['Etiqueta removida']);
    assert.deepEqual(previewOf('transferir', {}, {}), ['Setor do menu']);
});

test('errorNodeIds só devolve blocos que existem', () => {
    const ids = errorNodeIds(['menu: sem ligação', 'fantasma: x', 'Nenhum caminho termina em Transferir.'], ['menu', 'a']);
    assert.deepEqual([...ids], ['menu']);
});

test('arrange: linear, ramo, ciclo e bloco solto', () => {
    const n = (id, type = 'mensagem') => ({ id, type });
    const linear = arrange([n('i', 'inicio'), n('a'), n('b')], [{ from: 'i', port: 'out', to: 'a' }, { from: 'a', port: 'out', to: 'b' }]);
    assert.deepEqual([linear.i.x, linear.a.x, linear.b.x], [0, 340, 680]);

    const ramo = arrange([n('i', 'inicio'), n('a'), n('b')], [{ from: 'i', port: 'out', to: 'a' }, { from: 'i', port: 'out', to: 'b' }]);
    assert.equal(ramo.a.x, ramo.b.x);
    assert.notEqual(ramo.a.y, ramo.b.y);

    const ciclo = arrange([n('i', 'inicio'), n('m', 'menu')], [{ from: 'i', port: 'out', to: 'm' }, { from: 'm', port: 'opt:1', to: 'm' }]);
    for (const p of Object.values(ciclo)) assert.ok(Number.isFinite(p.x) && Number.isFinite(p.y));

    const solto = arrange([n('i', 'inicio'), n('a'), n('s')], [{ from: 'i', port: 'out', to: 'a' }, { from: 'a', port: 'out', to: 'fantasma' }]);
    assert.equal(solto.s.x, 680);
    assert.ok(Object.values(solto).every((p) => Number.isFinite(p.x) && Number.isFinite(p.y)));
});

test('duplicate: id novo, +40, dados clonados; início recusado', () => {
    const node = { id: 'a', type: 'menu', x: 10, y: 20, data: { opcoes: ['A'] } };
    const copy = duplicate(node, 'b');
    assert.equal(copy.id, 'b');
    assert.equal(copy.x, 50);
    assert.equal(copy.y, 60);
    assert.deepEqual(copy.data, node.data);
    assert.notEqual(copy.data, node.data);
    assert.notEqual(copy.data.opcoes, node.data.opcoes);
    assert.equal(duplicate({ id: 'i', type: 'inicio', x: 0, y: 0, data: {} }, 'z'), null);
});

test('History: ida e volta, igual ignorado, limite e refazer zerado', () => {
    const h = new History();
    h.push('a');
    h.push('a');
    assert.equal(h.canUndo(), true);
    assert.equal(h.undo('b'), 'a');
    assert.equal(h.canUndo(), false);
    assert.equal(h.canRedo(), true);
    assert.equal(h.redo('a'), 'b');
    assert.equal(h.undo('b'), 'a');
    h.push('c');
    assert.equal(h.canRedo(), false);
    assert.equal(h.undo('x'), 'c');
    assert.equal(new History().undo('x'), null);
    assert.equal(new History().redo('x'), null);

    const lim = new History(50);
    for (let i = 0; i < 80; i++) lim.push(String(i));
    let n = 0;
    let cur = 'fim';
    while ((cur = lim.undo(cur)) !== null) n++;
    assert.equal(n, 50);
});

test('connectionPath: curva suave que termina antes da bolinha de entrada', () => {
    assert.equal(connectionPath({ x: 0, y: 0 }, { x: 300, y: 100 }), 'M 0 0 C 145.5 0, 145.5 100, 291 100');
    assert.equal(connectionPath({ x: 0, y: 0 }, { x: 20, y: 0 }), 'M 0 0 C 70 0, -59 0, 11 0', 'ligação curta não fica rígida');
});

test('connectionPath: ligação que volta e pontos ausentes não geram NaN', () => {
    const back = connectionPath({ x: 500, y: 0 }, { x: 100, y: 200 });

    assert.ok(!back.includes('NaN'));
    assert.ok(back.startsWith('M 500 0 C 704.5 0,'));
    assert.equal(connectionPath(null, { x: 1, y: 1 }), '');
    assert.equal(connectionPath({ x: 1, y: 1 }, undefined), '');
});

test('clampToViewport: o menu cabe na tela, com margem', () => {
    assert.deepEqual(clampToViewport(100, 100, 200, 300, 1000, 800), { x: 100, y: 100 });
    assert.deepEqual(clampToViewport(900, 700, 200, 300, 1000, 800), { x: 792, y: 492 }, 'perto do canto inferior direito sobe e recua');
    assert.deepEqual(clampToViewport(-20, -5, 200, 300, 1000, 800), { x: 8, y: 8 });
    assert.deepEqual(clampToViewport(50, 50, 400, 900, 300, 600), { x: 8, y: 8 }, 'maior que a tela fica no canto, sem valor negativo');
});

test('hasPositions: sem coordenada é falso; 0,0 explícito e um nó com posição valem', () => {
    assert.equal(hasPositions([{ id: 'a' }, { id: 'b', x: null, y: null }]), false);
    assert.equal(hasPositions([]), false);
    assert.equal(hasPositions(undefined), false);
    assert.equal(hasPositions([{ id: 'a', x: 0, y: 0 }]), true);
    assert.equal(hasPositions([{ id: 'a' }, { id: 'b', x: 340, y: 150 }]), true);
    assert.equal(hasPositions([{ id: 'a', x: 10 }]), false);
});

test('fitScale: nunca abaixo do piso legível, e fluxo pequeno segue enquadrado', async () => {
    const { MIN_FIT_ZOOM, fitScale } = await import('../../resources/js/flow-editor/appearance.js');

    assert.equal(MIN_FIT_ZOOM, 0.9);
    assert.equal(fitScale(0.15), 0.9);
    assert.equal(fitScale(0.9), 0.9);
    assert.equal(fitScale(1.3), 1.3);
    assert.equal(fitScale(0.3, 0.5), 0.5);
});

test('anchorTranslate: ancora o Início a 24 px; sem Início, o bloco mais ao canto', async () => {
    const { anchorTranslate } = await import('../../resources/js/flow-editor/appearance.js');
    const positions = [{ type: 'mensagem', x: 300, y: 200 }, { type: 'inicio', x: 100, y: 50 }, { type: 'transferir', x: 900, y: 700 }];

    assert.deepEqual(anchorTranslate(positions, 0.9), { x: 24 - 100 * 0.9, y: 24 - 50 * 0.9 });
    assert.deepEqual(anchorTranslate(positions.filter((p) => p.type !== 'inicio'), 1), { x: 24 - 300, y: 24 - 200 });
    assert.deepEqual(anchorTranslate([], 1), { x: 24, y: 24 });
});

test('anchorTranslate: o Início fica abaixo do recuo da barra; sem recuo, igual ao de antes', async () => {
    const { anchorTranslate } = await import('../../resources/js/flow-editor/appearance.js');
    const positions = [{ type: 'inicio', x: 100, y: 50 }];

    assert.deepEqual(anchorTranslate(positions, 0.9, 56), { x: 24 - 100 * 0.9, y: 56 + 24 - 50 * 0.9 });
    assert.deepEqual(anchorTranslate(positions, 0.9), anchorTranslate(positions, 0.9, 0));
});

test('insetScale: o enquadramento cabe na área livre abaixo da barra', async () => {
    const { insetScale } = await import('../../resources/js/flow-editor/appearance.js');

    assert.equal(insetScale(600, 0), 0.9);
    assert.equal(insetScale(600, 60), 0.9 * (1 - 60 / 600));
    assert.equal(insetScale(0, 56), 0.9);
});

test('fitPlan: fluxo pequeno mantém o zoom e só desce meia barra', async () => {
    const { fitPlan } = await import('../../resources/js/flow-editor/appearance.js');

    assert.deepEqual(fitPlan({ k: 1, x: 10, y: 20, inset: 56, positions: () => [] }), { scale: 1, x: 10, y: 48 });
});

test('fitPlan não lê as posições quando o zoom fica', async () => {
    const { fitPlan } = await import('../../resources/js/flow-editor/appearance.js');
    const positions = () => {
        throw new Error('lido');
    };

    assert.deepEqual(fitPlan({ k: 1, x: 10, y: 20, inset: 56, positions }), { scale: 1, x: 10, y: 48 });
});

test('fitPlan: fluxo médio, acima do piso, não ancora o Início', async () => {
    const { fitPlan } = await import('../../resources/js/flow-editor/appearance.js');

    assert.deepEqual(fitPlan({ k: 0.95, x: 5, y: 10, inset: 56, positions: () => [{ type: 'inicio', x: 100, y: 50 }] }), { scale: 0.95, x: 5, y: 38 });
});

test('fitPlan: fluxo alto cai no piso e ancora o Início abaixo da barra', async () => {
    const { fitPlan } = await import('../../resources/js/flow-editor/appearance.js');
    const positions = () => [{ type: 'inicio', x: 100, y: 50 }];

    assert.deepEqual(fitPlan({ k: 0.5, x: 7, y: 9, inset: 56, positions }), { scale: 0.9, x: 24 - 100 * 0.9, y: 56 + 24 - 50 * 0.9 });
});

test('os erros citam o nome do bloco, não o id interno; blocos de mesmo nome são numerados', () => {
    const nodes = [
        { id: 'n1', type: 'inicio', data: {} },
        { id: 'nmxiu6nj4fs', type: 'pergunta', data: { texto: 'Qual é o seu nome?' } },
        { id: 'n3', type: 'etiquetar', data: {} },
        { id: 'n4', type: 'etiquetar', data: {} },
        { id: 'n5', type: 'mensagem', data: { texto: '' } },
    ];
    const names = blockNames(nodes, (type) => BLOCKS[type].label);

    assert.equal(errorText('nmxiu6nj4fs: saída "out" sem ligação.', names), 'Pergunta “Qual é o seu nome?”: falta ligar a saída do bloco.');
    assert.equal(errorText('n4: escolha a etiqueta.', names), 'Etiquetar (2º): escolha a etiqueta.');
    assert.equal(errorText('n5: escreva o texto.', names), 'Mensagem: escreva o texto.');
    assert.equal(errorText('fantasma: não é alcançado.', names), 'fantasma: não é alcançado.');
    assert.equal(errorText('O fluxo precisa de um bloco Encerrar.', names), 'O fluxo precisa de um bloco Encerrar.');
});

test('errorText troca a porta do erro pelo nome da saída que a pessoa vê', () => {
    const names = new Map([['n1', 'Condição'], ['n2', 'Mensagem']]);
    const label = (id, port) => ({ 'n1|true': 'Aberto', 'n2|out': '' })[`${id}|${port}`];

    assert.equal(errorText('n1: saída "true" sem ligação.', names, label), 'Condição: falta ligar a saída “Aberto”.');
    assert.equal(errorText('n2: saída "out" sem ligação.', names, label), 'Mensagem: falta ligar a saída do bloco.');
    assert.equal(errorText('n2: escreva o texto.', names, label), 'Mensagem: escreva o texto.');
});

test('linkChoices lista os outros blocos, nunca o próprio nem o Início', () => {
    const nodes = [{ id: 'a', type: 'inicio' }, { id: 'b', type: 'mensagem' }, { id: 'c', type: 'encerrar' }];
    const names = new Map([['a', 'Início'], ['b', 'Mensagem'], ['c', 'Encerrar']]);

    assert.deepEqual(linkChoices(nodes, names, 'b'), [{ id: 'c', name: 'Encerrar' }]);
    assert.deepEqual(linkChoices(nodes, names, 'a'), [{ id: 'b', name: 'Mensagem' }, { id: 'c', name: 'Encerrar' }]);
});

for (const [dx, dy, text] of [[-10, 0, 'para a esquerda'], [10, 0, 'para a direita'], [0, -50, 'para cima'], [0, 50, 'para baixo']]) {
    test(`moveText anuncia o movimento ${text}`, () => {
        assert.equal(moveText('Mensagem', dx, dy), `Bloco Mensagem movido ${text}.`);
    });
}
