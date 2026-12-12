import assert from 'node:assert/strict';
import { test } from 'node:test';

import { createLeaveGuard, planChoice, planLeave } from '../../resources/js/flow-editor/leave-guard.js';

// Sair do editor com mudança não salva: o Livewire avisa (livewire:navigate, cancelável) e a aba avisa (beforeunload).
const janela = () => {
    const ouvintes = {};
    const chamadas = [];

    return {
        ouvintes,
        chamadas,
        history: { state: { alpine: { snapshotIdx: 'editor' } }, pushState: (...args) => chamadas.push(['push', ...args]), go: (n) => chamadas.push(['go', n]) },
        location: { href: 'http://localhost/automacao/3', reload: () => chamadas.push(['reload']) },
        Alpine: { navigate: (url) => chamadas.push(['navigate', url]) },
        addEventListener: (tipo, fn) => (ouvintes[tipo] ??= new Set()).add(fn),
        removeEventListener: (tipo, fn) => ouvintes[tipo]?.delete(fn),
    };
};

const navegacao = (url, { history = false, defaultPrevented = false } = {}) => ({
    detail: { url: new URL(url, 'http://localhost'), history },
    defaultPrevented,
    prevented: false,
    preventDefault() {
        this.prevented = true;
    },
});

const montar = (dirty = true) => {
    const win = janela();
    const estado = { dirty, perguntas: 0, agora: 1000 };
    const guard = createLeaveGuard({ win, isDirty: () => estado.dirty, ask: () => estado.perguntas++, now: () => estado.agora });

    guard.arm();

    return { win, estado, guard, navegar: (evento) => [...win.ouvintes['livewire:navigate']].forEach((fn) => fn(evento)) };
};

for (const [nome, dirty, opcoes, plano] of [
    ['sem mudança deixa sair', false, {}, 'pass'],
    ['sem mudança deixa o Voltar passar', false, { history: true }, 'pass'],
    ['com mudança, link: pergunta', true, {}, 'ask'],
    ['com mudança, Voltar: pergunta e repõe a entrada', true, { history: true }, 'ask-history'],
    ['evento já cancelado por outro ouvinte é ignorado', true, { defaultPrevented: true }, 'pass'],
]) {
    test(`planLeave: ${nome}`, () => {
        assert.equal(planLeave({ dirty, ...opcoes }), plano);
    });
}

for (const [nome, choice, saved, plano] of [
    ['continuar editando fica', 'stay', true, 'stay'],
    ['sair sem salvar sai', 'discard', false, 'leave'],
    ['salvar e sair, salvo: sai', 'save', true, 'leave'],
    ['salvar e sair, recusado: fica', 'save', false, 'stay'],
]) {
    test(`planChoice: ${nome}`, () => {
        assert.equal(planChoice({ choice, saved }), plano);
    });
}

test('link com mudança: cancela, pergunta uma vez e não mexe no histórico', () => {
    const { win, estado, navegar } = montar();
    const evento = navegacao('/inbox');

    navegar(evento);

    assert.equal(evento.prevented, true);
    assert.equal(estado.perguntas, 1);
    assert.deepEqual(win.chamadas, []);
});

test('sem mudança (logo depois de salvar) o link segue sem pergunta', () => {
    const { estado, navegar } = montar(false);
    const evento = navegacao('/inbox');

    navegar(evento);

    assert.equal(evento.prevented, false);
    assert.equal(estado.perguntas, 0);
});

test('Voltar com mudança: cancela e repõe a entrada do editor uma vez', () => {
    const { win, estado, navegar } = montar();
    const evento = navegacao('/automacao', { history: true });

    navegar(evento);

    assert.equal(evento.prevented, true);
    assert.equal(estado.perguntas, 1);
    assert.deepEqual(win.chamadas, [['push', { alpine: { snapshotIdx: 'editor' } }, '', 'http://localhost/automacao/3']]);
});

test('segundo aviso com o diálogo aberto é cancelado sem abrir outro diálogo', () => {
    const { estado, navegar } = montar();
    const segundo = navegacao('/contatos');

    navegar(navegacao('/inbox'));
    navegar(segundo);

    assert.equal(segundo.prevented, true);
    assert.equal(estado.perguntas, 1);
});

for (const [nome, opcoes, esperado] of [
    ['link', {}, ['navigate', 'http://localhost/inbox']],
    ['Voltar', { history: true }, ['go', -1]],
]) {
    test(`sair sem salvar (${nome}): desarma tudo e segue para o destino`, () => {
        const { win, guard, navegar } = montar();

        navegar(navegacao('/inbox', opcoes));
        win.chamadas.length = 0;
        guard.leave();

        assert.deepEqual(win.chamadas, [esperado]);
        assert.equal(win.ouvintes['livewire:navigate'].size, 0);
        assert.equal(win.ouvintes.beforeunload.size, 0);
        assert.equal(guard.pending, null);
    });
}

test('sair sem salvar pelo Voltar recarrega a página de destino quando a volta termina', () => {
    const { win, guard, navegar } = montar();

    navegar(navegacao('/inbox', { history: true }));
    win.chamadas.length = 0;
    guard.leave();
    win.ouvintes.popstate.forEach((fn) => fn());

    assert.deepEqual(win.chamadas, [['go', -1], ['reload']]);
});

test('continuar editando: o Voltar seguinte pergunta de novo', () => {
    const { win, estado, guard, navegar } = montar();

    navegar(navegacao('/automacao', { history: true }));
    assert.equal(guard.stay(), true);
    assert.equal(guard.stay(), false);
    navegar(navegacao('/automacao', { history: true }));

    assert.equal(estado.perguntas, 2);
    assert.equal(win.chamadas.filter(([tipo]) => tipo === 'push').length, 2);
});

test('fechar a aba com mudança mostra o aviso do navegador; sem mudança, não', () => {
    const { win, estado } = montar();
    const aviso = { prevented: false, preventDefault() { this.prevented = true; } };

    [...win.ouvintes.beforeunload].forEach((fn) => fn(aviso));
    assert.equal(aviso.prevented, true);
    assert.equal(aviso.returnValue, '');

    estado.dirty = false;
    const semAviso = { prevented: false, preventDefault() { this.prevented = true; } };
    [...win.ouvintes.beforeunload].forEach((fn) => fn(semAviso));
    assert.equal(semAviso.prevented, false);
});

test('clique num link guarda o link para devolver o foco; o teclado e o "continuar editando" o esquecem', () => {
    const { win, guard } = montar();
    const link = { closest: (seletor) => (seletor === 'a[href]' ? link : null) };
    const botao = { closest: () => null };
    const disparar = (tipo, evento) => [...win.ouvintes[tipo]].forEach((fn) => fn(evento));

    disparar('pointerdown', { target: botao });
    assert.equal(guard.pressed, null);

    disparar('pointerdown', { target: link });
    assert.equal(guard.pressed, link);

    disparar('keydown', {});
    assert.equal(guard.pressed, null);

    disparar('pointerdown', { target: link });
    guard.stay();
    assert.equal(guard.pressed, null);
});

test('link clicado que não navegou não volta a valer num Voltar do navegador muito depois', () => {
    const { win, estado, guard } = montar();
    const link = { closest: () => link };

    [...win.ouvintes.pointerdown].forEach((fn) => fn({ target: link }));
    estado.agora += 10_000;

    assert.equal(guard.pressed, null);
});

test('armar e desarmar 3 vezes não deixa ouvinte para trás', () => {
    const { win, guard } = montar();

    for (let i = 0; i < 3; i++) {
        guard.disarm();
        guard.arm();
        guard.arm();
    }
    guard.disarm();

    assert.equal(win.ouvintes['livewire:navigate'].size, 0);
    assert.equal(win.ouvintes.beforeunload.size, 0);
    assert.equal(win.ouvintes.pointerdown.size, 0);
    assert.equal(win.ouvintes.keydown.size, 0);
});
