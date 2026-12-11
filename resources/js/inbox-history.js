// Voltar do sistema no Inbox (e, com `wide`/`param`, o painel do Histórico de `lg` para cima), só abaixo de `lg` (decisão 6): fecha a folha de detalhes, depois a conversa (volta à Fila), depois sai do app.
// Cada nível aberto tem uma entrada no histórico, marcada em `history.state.inbox` (nível 0 Fila, 1 conversa, 2 folha). A conversa
// ganha `?ticket=ID` (o `Inbox::mount` já o lê e só abre o que a pessoa pode ver). As entradas que não têm a marca são nível 0.
// Os botões da própria tela (Voltar, Fechar, véu, Esc) desfazem a entrada em vez de empilhar outra.

const NARROW = '(max-width: 1023.98px)';

export const levelOf = ({ ticketId, sheet }) => (ticketId == null ? 0 : sheet ? 2 : 1);

// O que fazer com o histórico depois que a tela mudou. `initial`: primeira leitura depois de a tela montar (carga, recarga, voltar de outra tela).
// Recarregar na folha (que não volta) ou com um ticket que a pessoa já não vê deixa a entrada acima da tela: o mesmo "back" a desfaz.
export function planSync({ narrow, entry, ui, initial }) {
    if (!narrow) return { type: 'none' };
    // Link direto (`/inbox?ticket=ID`): sem a Fila atrás, o voltar sairia do app direto da conversa.
    if (initial && ui.level > 0 && entry.level === 0) return { type: 'seed' };
    if (ui.level > entry.level) return { type: 'push' };
    if (ui.level < entry.level) return { type: 'back', steps: entry.level - ui.level };
    // Trocar de conversa não empilha: a mesma entrada passa a apontar para o novo ticket.
    if (ui.level > 0 && ui.ticketId !== entry.ticketId) return { type: 'replace' };
    return { type: 'none' };
}

// O que fechar (ou reabrir, no "avançar") para a tela acompanhar a entrada a que o navegador chegou.
export function planPop({ narrow, target, ui }) {
    if (!narrow) return [];
    const actions = [];

    if (target.level < ui.level) {
        if (ui.level === 2) actions.push('closeSheet');
        if (target.level === 0) actions.push('deselect');
    } else if (target.level > ui.level) {
        if (ui.level === 0) actions.push('select');
        else if (target.level === 2) actions.push('openSheet');
    }

    return actions;
}

let controller = null;
let initial = false;
// Nível esperado enquanto o servidor fecha a conversa (`deselect`): até lá a tela ainda mostra o ticket e não pode empilhar de novo.
let expected = null;
// `history.go` só vale quando o `popstate` chega; até lá outro aviso da tela não pode desfazer a mesma entrada de novo.
let going = false;
// Conversa que o voltar do sistema está fechando: quando o servidor a fecha, o foco volta ao card dela na Fila (senão cai no BODY).
let returnTo = null;

const isNarrow = () => window.matchMedia(NARROW).matches;
// O painel do Histórico (`wide`) é o contrário: o voltar só vale de `lg` para cima; abaixo disso o Histórico segue a Fase 3, sem entradas.
const isActive = () => (controller.wide ? !isNarrow() : isNarrow());
const entryOf = (state) => ({ level: state?.inbox?.level ?? 0, ticketId: state?.inbox?.ticketId ?? null });
const uiOf = () => {
    const ui = controller.ui();
    return { level: levelOf(ui), ticketId: ui.ticketId };
};
const mark = (level, ticketId) => ({ inbox: { level, ticketId } });
const urlFor = (ticketId) => {
    const url = new URL(window.location.href);
    const param = controller.param ?? 'ticket';
    if (ticketId == null) url.searchParams.delete(param);
    else url.searchParams.set(param, ticketId);
    return url.pathname + url.search + url.hash;
};

export function bindInboxHistory(next) {
    controller = next;
    initial = true;
    expected = null;
    returnTo = null;
    going = false;
    window.addEventListener('popstate', handleInboxPop);
}

// A tela saiu do Inbox (`wire:navigate`): o `popstate` de uma entrada nossa deixa de valer, para não haver laço.
export function unbindInboxHistory() {
    window.removeEventListener('popstate', handleInboxPop);
    controller = null;
    expected = null;
    returnTo = null;
}

// `source`: 'ticket' (o servidor abriu, trocou ou fechou a conversa) ou 'sheet' (a folha abriu ou fechou).
export function syncInboxHistory(source) {
    if (controller === null || going) return;

    const ui = uiOf();
    if (expected !== null) {
        if (source !== 'ticket' && ui.level !== expected) return;
        expected = null;
    }

    if (returnTo !== null && ui.ticketId === null) {
        controller.focusQueue(returnTo);
        returnTo = null;
    }

    // No painel o Livewire (`#[Url]`) já escreveu o ?ticketId= na entrada da lista antes deste aviso: sempre a reescreve (seed).
    const plan = planSync({ narrow: isActive(), entry: entryOf(window.history.state), ui, initial: initial || controller.wide === true });
    initial = false;

    if (plan.type === 'seed') {
        // A entrada é do Livewire e guarda `alpine.url` (com ?ticket=): sem reescrevê-la, o voltar depois de recarregar a busca de novo e reabre a conversa.
        const queue = { ...window.history.state, ...mark(0, null) };
        if (queue.alpine?.url) queue.alpine = { ...queue.alpine, url: new URL(urlFor(null), window.location.href).href };
        window.history.replaceState(queue, '', urlFor(null));
        // Folha já aberta nesta primeira leitura (aberta logo após carregar): a conversa ganha a própria entrada antes, senão o primeiro voltar pularia da folha direto à Fila.
        window.history.pushState(mark(1, ui.ticketId), '', urlFor(ui.ticketId));
        if (ui.level === 2) window.history.pushState(mark(2, ui.ticketId), '', urlFor(ui.ticketId));
    } else if (plan.type === 'push') {
        window.history.pushState(mark(ui.level, ui.ticketId), '', urlFor(ui.ticketId));
    } else if (plan.type === 'replace') {
        window.history.replaceState({ ...window.history.state, ...mark(ui.level, ui.ticketId) }, '', urlFor(ui.ticketId));
    } else if (plan.type === 'back') {
        going = true;
        setTimeout(() => { going = false; }, 500);
        window.history.go(-plan.steps);
    }
}

export function handleInboxPop(event) {
    going = false;
    if (controller === null) return;

    const target = entryOf(event.state);
    const actions = planPop({ narrow: isActive(), target, ui: uiOf() });

    if (actions.includes('deselect')) {
        expected = target.level;
        returnTo = uiOf().ticketId;
    }

    for (const action of actions) {
        if (action === 'select') controller.select(target.ticketId);
        else controller[action]();
    }
}

