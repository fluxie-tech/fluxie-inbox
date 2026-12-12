import assert from 'node:assert/strict';
import { after, test } from 'node:test';

// Voltar do sistema no celular (decisão 6): fecha a folha, depois a conversa, depois sai do Inbox.
// A regra é pura (planSync/planPop); o resto liga essa regra ao histórico do navegador (aqui, um histórico de mentira).
const originalWindow = globalThis.window;
const {
    levelOf, planSync, planPop, bindInboxHistory, unbindInboxHistory, syncInboxHistory, handleInboxPop,
} = await import('../../resources/js/inbox-history.js');

after(() => {
    if (originalWindow === undefined) delete globalThis.window;
    else globalThis.window = originalWindow;
});

const fakeWindow = ({ narrow = true, state = null, href = 'http://localhost:8000/inbox' } = {}) => {
    const calls = [];
    const win = {
        calls,
        matchMedia: () => ({ matches: narrow }),
        location: { href },
        addEventListener: () => {},
        removeEventListener: () => {},
        history: {
            state,
            pushState: (s, _t, url) => { calls.push(['push', s.inbox, url]); win.history.state = s; },
            replaceState: (s, _t, url) => { calls.push(['replace', s.inbox, url]); win.history.state = s; },
            go: (n) => calls.push(['go', n]),
        },
    };
    globalThis.window = win;
    return win;
};

const controller = (ui) => {
    const log = [];
    return {
        log,
        ui: () => ui,
        closeSheet: () => log.push('closeSheet'),
        openSheet: () => log.push('openSheet'),
        deselect: () => log.push('deselect'),
        select: (id) => log.push(`select:${id}`),
        focusQueue: (id) => log.push(`focusQueue:${id}`),
    };
};

test('o nível da tela: Fila 0, conversa 1, folha 2', () => {
    assert.equal(levelOf({ ticketId: null, sheet: false }), 0);
    assert.equal(levelOf({ ticketId: 5, sheet: false }), 1);
    assert.equal(levelOf({ ticketId: 5, sheet: true }), 2);
});

const popCases = {
    'folha aberta, voltar a 1: fecha só a folha': [true, { level: 1 }, { level: 2 }, ['closeSheet']],
    'conversa aberta, voltar a 0: sai da conversa': [true, { level: 0 }, { level: 1 }, ['deselect']],
    'folha aberta, voltar duas entradas: fecha folha e conversa': [true, { level: 0 }, { level: 2 }, ['closeSheet', 'deselect']],
    'na Fila: nada a fechar': [true, { level: 0 }, { level: 0 }, []],
    'avançar a uma conversa: abre': [true, { level: 1, ticketId: 5 }, { level: 0 }, ['select']],
    'avançar à folha: abre': [true, { level: 2, ticketId: 5 }, { level: 1 }, ['openSheet']],
    'desktop: o voltar nunca mexe na tela': [false, { level: 0 }, { level: 2 }, []],
};
for (const [nome, [narrow, target, ui, esperado]] of Object.entries(popCases)) {
    test(`planPop: ${nome}`, () => {
        assert.deepEqual(planPop({ narrow, target: { ticketId: null, ...target }, ui: { ticketId: 5, ...ui } }), esperado);
    });
}

const syncCases = {
    'abrir a conversa pela Fila empilha uma entrada': [{ level: 0, ticketId: null }, { level: 1, ticketId: 5 }, false, 'push'],
    'abrir a folha empilha outra': [{ level: 1, ticketId: 5 }, { level: 2, ticketId: 5 }, false, 'push'],
    'trocar de conversa troca a entrada, não empilha': [{ level: 1, ticketId: 5 }, { level: 1, ticketId: 7 }, false, 'replace'],
    'Fechar a folha consome a própria entrada': [{ level: 2, ticketId: 5 }, { level: 1, ticketId: 5 }, false, 'back'],
    'Voltar da tela consome a própria entrada': [{ level: 1, ticketId: 5 }, { level: 0, ticketId: null }, false, 'back'],
    'tudo igual: nada': [{ level: 1, ticketId: 5 }, { level: 1, ticketId: 5 }, false, 'none'],
    'link direto com ?ticket=: a Fila entra atrás da conversa': [{ level: 0, ticketId: null }, { level: 1, ticketId: 5 }, true, 'seed'],
    'recarregar na folha (a folha não volta): a entrada de cima é desfeita': [{ level: 2, ticketId: 5 }, { level: 1, ticketId: 5 }, true, 'back'],
    'recarregar com ?ticket= que a pessoa não vê: volta à entrada da Fila': [{ level: 1, ticketId: 5 }, { level: 0, ticketId: null }, true, 'back'],
};
for (const [nome, [entry, ui, initial, tipo]] of Object.entries(syncCases)) {
    test(`planSync: ${nome}`, () => {
        assert.equal(planSync({ narrow: true, entry, ui, initial }).type, tipo);
    });
}

test('planSync: em tela larga o histórico nunca é tocado', () => {
    assert.equal(planSync({ narrow: false, entry: { level: 0, ticketId: null }, ui: { level: 2, ticketId: 5 }, initial: true }).type, 'none');
});

test('trocar de conversa grava o novo ?ticket= na mesma entrada, sem empilhar', () => {
    const win = fakeWindow({ state: { inbox: { level: 1, ticketId: 5 } }, href: 'http://localhost:8000/inbox?ticket=5' });
    bindInboxHistory(controller({ ticketId: 7, sheet: false }));

    syncInboxHistory('ticket');

    assert.deepEqual(win.calls, [['replace', { level: 1, ticketId: 7 }, '/inbox?ticket=7']]);
    unbindInboxHistory();
});

test('link direto com ?ticket=: a Fila vira a entrada de baixo e a conversa a de cima', () => {
    const win = fakeWindow({ state: null, href: 'http://localhost:8000/inbox?ticket=5' });
    bindInboxHistory(controller({ ticketId: 5, sheet: false }));

    syncInboxHistory('ticket');

    assert.deepEqual(win.calls, [
        ['replace', { level: 0, ticketId: null }, '/inbox'],
        ['push', { level: 1, ticketId: 5 }, '/inbox?ticket=5'],
    ]);
    unbindInboxHistory();
});

test('link direto aberto por wire:navigate: a entrada da Fila leva também a URL do Livewire sem ?ticket=, para o voltar depois de recarregar não reabrir a conversa', () => {
    const win = fakeWindow({
        state: { alpine: { url: 'http://localhost:8000/inbox?ticket=19', snapshotIdx: 'k' } },
        href: 'http://localhost:8000/inbox?ticket=19',
    });
    bindInboxHistory(controller({ ticketId: 19, sheet: false }));

    let queueEntry;
    const replace = win.history.replaceState;
    win.history.replaceState = (s, t, url) => { queueEntry = s; replace(s, t, url); };

    syncInboxHistory('ticket');

    assert.equal(queueEntry.alpine.url, 'http://localhost:8000/inbox');
    assert.equal(queueEntry.alpine.snapshotIdx, 'k');
    unbindInboxHistory();
});

test('folha aberta antes da primeira leitura (logo após carregar): a conversa ganha a própria entrada, para o primeiro voltar fechar só a folha', () => {
    const win = fakeWindow({ state: null, href: 'http://localhost:8000/inbox?ticket=11' });
    bindInboxHistory(controller({ ticketId: 11, sheet: true }));

    syncInboxHistory('sheet');

    assert.deepEqual(win.calls, [
        ['replace', { level: 0, ticketId: null }, '/inbox'],
        ['push', { level: 1, ticketId: 11 }, '/inbox?ticket=11'],
        ['push', { level: 2, ticketId: 11 }, '/inbox?ticket=11'],
    ]);
    unbindInboxHistory();
});

test('o voltar até a Fila devolve o foco ao card da conversa que estava aberta, quando o servidor a fecha', () => {
    fakeWindow({ state: { inbox: { level: 0, ticketId: null } } });
    const ui = { ticketId: 5, sheet: false };
    const ctl = controller(ui);
    bindInboxHistory(ctl);

    handleInboxPop({ state: { inbox: { level: 0, ticketId: null } } });
    assert.deepEqual(ctl.log, ['deselect']);

    ui.ticketId = null;
    syncInboxHistory('ticket');

    assert.deepEqual(ctl.log, ['deselect', 'focusQueue:5']);
    unbindInboxHistory();
});

test('Esc, véu ou Fechar na folha desfazem a entrada da folha', () => {
    const win = fakeWindow({ state: { inbox: { level: 2, ticketId: 5 } } });
    const ui = { ticketId: 5, sheet: true };
    bindInboxHistory(controller(ui));
    syncInboxHistory('ticket');

    ui.sheet = false;
    syncInboxHistory('sheet');

    assert.deepEqual(win.calls, [['go', -1]]);
    unbindInboxHistory();
});

test('dois avisos seguidos de que a folha fechou desfazem a entrada uma vez só', () => {
    const win = fakeWindow({ state: { inbox: { level: 2, ticketId: 5 } } });
    const ui = { ticketId: 5, sheet: true };
    bindInboxHistory(controller(ui));
    syncInboxHistory('ticket');

    ui.sheet = false;
    syncInboxHistory('sheet');
    syncInboxHistory('ticket');

    assert.deepEqual(win.calls, [['go', -1]]);
    unbindInboxHistory();
});

test('o voltar com a folha aberta fecha só a folha', () => {
    fakeWindow({ state: { inbox: { level: 1, ticketId: 5 } } });
    const ctl = controller({ ticketId: 5, sheet: true });
    bindInboxHistory(ctl);

    handleInboxPop({ state: { inbox: { level: 1, ticketId: 5 } } });

    assert.deepEqual(ctl.log, ['closeSheet']);
    unbindInboxHistory();
});

test('o voltar até a Fila: enquanto a conversa fecha no servidor, a folha fechada não empilha nada', () => {
    const win = fakeWindow({ state: { inbox: { level: 0, ticketId: null } } });
    const ui = { ticketId: 5, sheet: true };
    const ctl = controller(ui);
    bindInboxHistory(ctl);

    handleInboxPop({ state: { inbox: { level: 0, ticketId: null } } });
    ui.sheet = false;
    syncInboxHistory('sheet');
    ui.ticketId = null;
    syncInboxHistory('ticket');

    assert.deepEqual(ctl.log, ['closeSheet', 'deselect', 'focusQueue:5']);
    assert.deepEqual(win.calls, []);
    unbindInboxHistory();
});

test('em outra tela (wire:navigate) uma entrada nossa no voltar é ignorada, sem laço', () => {
    const win = fakeWindow({ state: { inbox: { level: 1, ticketId: 5 } } });
    const ctl = controller({ ticketId: 5, sheet: false });
    bindInboxHistory(ctl);
    unbindInboxHistory();

    handleInboxPop({ state: { inbox: { level: 0, ticketId: null } } });
    syncInboxHistory('ticket');

    assert.deepEqual(ctl.log, []);
    assert.deepEqual(win.calls, []);
});

// Desktop (a partir de lg): o ?ticket= acompanha a conversa da tela com replace; nunca há push nem go (o Voltar fica como está).
const desktopCases = {
    'abrir a conversa sem parâmetro na URL': ['http://localhost:8000/inbox', 5, [['replace', { level: 0, ticketId: null }, '/inbox?ticket=5']]],
    'chegou por ?ticket=A e abriu B': ['http://localhost:8000/inbox?ticket=3', 5, [['replace', { level: 0, ticketId: null }, '/inbox?ticket=5']]],
    'fechar a conversa tira o parâmetro': ['http://localhost:8000/inbox?ticket=5', null, [['replace', { level: 0, ticketId: null }, '/inbox']]],
    'primeira leitura com URL e tela iguais': ['http://localhost:8000/inbox?ticket=5', 5, []],
    'sem conversa e sem parâmetro': ['http://localhost:8000/inbox', null, []],
};
for (const [nome, [href, ticketId, esperado]] of Object.entries(desktopCases)) {
    test(`desktop: ${nome}`, () => {
        const win = fakeWindow({ narrow: false, state: null, href });
        bindInboxHistory(controller({ ticketId, sheet: false }));

        syncInboxHistory('ticket');

        assert.deepEqual(win.calls, esperado);
        unbindInboxHistory();
    });
}

test('desktop: o replace leva junto a URL do Livewire (alpine.url), para voltar de outra tela não reabrir o ticket velho', () => {
    const win = fakeWindow({
        narrow: false,
        state: { alpine: { url: 'http://localhost:8000/inbox?ticket=3', snapshotIdx: 'k' } },
        href: 'http://localhost:8000/inbox?ticket=3',
    });
    bindInboxHistory(controller({ ticketId: 5, sheet: false }));

    syncInboxHistory('ticket');

    assert.equal(win.history.state.alpine.url, 'http://localhost:8000/inbox?ticket=5');
    assert.equal(win.history.state.alpine.snapshotIdx, 'k');
    unbindInboxHistory();
});

test('desktop: o ticket vindo do Livewire como número bate com o ?ticket= da URL (texto)', () => {
    assert.equal(planSync({ narrow: false, desktop: true, entry: { level: 0, ticketId: null }, ui: { level: 1, ticketId: 5 }, initial: false, urlTicketId: '5' }).type, 'none');
});

// Histórico (decisão 23): a transcrição é um painel de `lg` para cima, e é nessa largura que o voltar do navegador a fecha. O parâmetro da URL é `ticketId`.
const painel = (ui) => ({ ...controller(ui), wide: true, param: 'ticketId' });

test('painel do Histórico em tela larga: abrir o ticket empilha uma entrada com ?ticketId=', () => {
    const win = fakeWindow({ narrow: false, state: { inbox: { level: 0, ticketId: null } }, href: 'http://localhost:8000/history?q=ana' });
    bindInboxHistory(painel({ ticketId: 5, sheet: false }));
    syncInboxHistory('ticket');
    unbindInboxHistory();

    assert.deepEqual(win.calls, [
        ['replace', { level: 0, ticketId: null }, '/history?q=ana'],
        ['push', { level: 1, ticketId: 5 }, '/history?q=ana&ticketId=5'],
    ]);
});

test('painel do Histórico em tela larga: o voltar do navegador fecha o painel', () => {
    fakeWindow({ narrow: false, state: { inbox: { level: 0, ticketId: null } } });
    const ctl = painel({ ticketId: 5, sheet: false });
    bindInboxHistory(ctl);

    handleInboxPop({ state: { inbox: { level: 0, ticketId: null } } });
    unbindInboxHistory();

    assert.deepEqual(ctl.log, ['deselect']);
});

test('Histórico abaixo de lg: o voltar do sistema fecha a folha e depois a conversa, em vez de sair da página', () => {
    const win = fakeWindow({ narrow: true, state: { inbox: { level: 0, ticketId: null } }, href: 'http://localhost:8000/historico' });
    const ui = { ticketId: 5, sheet: false };
    const ctl = painel(ui);
    bindInboxHistory(ctl);
    syncInboxHistory('ticket');

    ui.sheet = true;
    syncInboxHistory('sheet');

    assert.deepEqual(win.calls, [
        ['replace', { level: 0, ticketId: null }, '/historico'],
        ['push', { level: 1, ticketId: 5 }, '/historico?ticketId=5'],
        ['push', { level: 2, ticketId: 5 }, '/historico?ticketId=5'],
    ]);

    handleInboxPop({ state: { inbox: { level: 1, ticketId: 5 } } });
    ui.sheet = false;
    handleInboxPop({ state: { inbox: { level: 0, ticketId: null } } });
    unbindInboxHistory();

    assert.deepEqual(ctl.log, ['closeSheet', 'deselect']);
});

test('painel do Histórico: abrir um ticket depois da carga tira o ?ticketId= da entrada da lista (o Livewire já o escreveu nela) antes de empilhar o painel', () => {
    const win = fakeWindow({ narrow: false, state: { alpine: { url: 'http://localhost:8000/historico?ticketId=5' } }, href: 'http://localhost:8000/historico?ticketId=5' });
    const ui = { ticketId: null, sheet: false };
    bindInboxHistory(painel(ui));
    syncInboxHistory('ticket');

    ui.ticketId = 5;
    syncInboxHistory('ticket');
    unbindInboxHistory();

    assert.deepEqual(win.calls, [
        ['replace', { level: 0, ticketId: null }, '/historico'],
        ['push', { level: 1, ticketId: 5 }, '/historico?ticketId=5'],
    ]);
});
