// Lógica pura do visual do editor (sem DOM): categorias, ícones, prévia do conteúdo, blocos com erro, organizar, duplicar e histórico.
// Fica fora do Rete para rodar sob `node --test`.

export const CATEGORIES = {
    inicio: { label: 'Início' },
    fala: { label: 'Falas' },
    espera: { label: 'Esperas' },
    logica: { label: 'Decisões' },
    acao: { label: 'Ações' },
    fim: { label: 'Fim' },
};

// Miolo de SVG 24x24 (traço), desenhado dentro de <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">.
export const ICONS = {
    play: '<path d="M7 5l12 7-12 7z"/>',
    chat: '<path d="M4 5h16v11H9l-5 4z"/>',
    list: '<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
    question: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 115 0c0 1.5-2.5 2-2.5 3.5M12 17h.01"/>',
    branch: '<path d="M6 4v8a4 4 0 004 4h4M6 4a2 2 0 100 .01M18 16a2 2 0 100 .01M6 12h8"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    image: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 16l5-5 4 4 3-3 6 6"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 20c1-4 4-6 8-6s7 2 8 6"/>',
    tag: '<path d="M3 12V4h8l10 10-8 8z"/><path d="M7.5 7.5h.01"/>',
    forward: '<path d="M4 12h14M13 6l6 6-6 6"/>',
    note: '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 13h7M9 17h5"/>',
    stop: '<rect x="6" y="6" width="12" height="12" rx="2"/>',
    alert: '<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/>',
    running: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3" fill="currentColor"/>',
};

const BY_TYPE = {
    inicio: 'inicio',
    mensagem: 'fala',
    menu_setores: 'fala',
    menu: 'fala',
    pergunta: 'fala',
    midia: 'fala',
    esperar: 'espera',
    condicao: 'logica',
    salvar_contato: 'acao',
    etiquetar: 'acao',
    nota: 'acao',
    transferir: 'acao',
    encerrar: 'fim',
};

export function categoryOf(type) {
    return BY_TYPE[type] ?? 'acao';
}

const MAX_LINE = 60;
const OPS = { igual: 'é igual a', diferente: 'é diferente de', contem: 'contém', preenchida: 'está preenchida' };

function clip(value) {
    const text = String(value ?? '').replace(/\s+/g, ' ').trim();

    if (text === '') return '(sem texto)';

    return text.length > MAX_LINE ? `${text.slice(0, MAX_LINE - 1)}…` : text;
}

/** "Setor" ou "Setor → Pessoa" do bloco Transferir; setor ou pessoa que sumiu aparece como removido. */
function transferTarget(d, lookups) {
    const find = (list, id) => (list ?? []).find((item) => String(item.id) === String(id))?.name;
    const empty = (value) => value == null || value === '';
    const sector = d.fila_geral === true ? 'Fila geral (sem setor)' : empty(d.setor_id) ? 'Setor do menu' : (find(lookups.sectors, d.setor_id) ?? 'Setor removido');

    return empty(d.atribuir_a) ? sector : `${sector} → ${find(lookups.users, d.atribuir_a) ?? 'pessoa removida'}`;
}

/** Até 3 linhas curtas com o conteúdo do bloco, para mostrar dentro dele no canvas. */
export function previewOf(type, data, lookups = {}) {
    const d = data ?? {};
    const nameOf = (list, id) => (list ?? []).find((item) => String(item.id) === String(id))?.name;

    switch (type) {
        case 'inicio':
            return ['Começa aqui'];
        case 'encerrar':
            return ['Encerra o ticket'];
        case 'mensagem':
        case 'pergunta':
        case 'nota':
            return [clip(d.texto)];
        case 'midia':
            return [clip(d.legenda)];
        case 'menu_setores':
            return ['Lista os setores do menu'];
        case 'menu': {
            const options = Array.isArray(d.opcoes) ? d.opcoes : [];
            const shown = (options.length > 3 ? options.slice(0, 2) : options).map((o, i) => clip(`${i + 1} - ${o}`));

            return options.length > 3 ? [...shown, `+${options.length - 2}`] : shown.length ? shown : ['(sem opções)'];
        }
        case 'condicao':
            if (d.kind === 'nome') return ['O contato já tem nome?'];
            if (d.kind === 'retorno') return ['Já foi atendido antes?'];
            if (d.kind === 'etiqueta') return [clip(`Tem a etiqueta ${(nameOf(lookups.tags, d.tag_id) ?? 'removida')}?`)];

            return d.kind === 'variavel' ? [clip(`${d.var ?? ''} ${OPS[d.op] ?? ''} ${d.valor ?? ''}`)] : ['Dentro do horário?'];
        case 'esperar':
            return [`Digitando por ${d.segundos ?? 0} s`];
        case 'salvar_contato':
            return [clip(`${d.campo ?? ''} ← ${d.variavel ?? ''}`)];
        case 'etiquetar':
            return [clip(nameOf(lookups.tags, d.tag_id) ?? 'Etiqueta removida')];
        case 'transferir':
            return [clip(transferTarget(d, lookups))];
        default:
            return [];
    }
}

/** Ids dos blocos citados por erros no formato "<id>: mensagem" que existem no canvas. */
export function errorNodeIds(errors, nodeIds) {
    const known = new Set(nodeIds);
    const found = new Set();

    for (const error of errors ?? []) {
        const id = String(error).split(': ')[0];

        if (known.has(id)) found.add(id);
    }

    return found;
}

const NAMED_BY_TEXT = ['mensagem', 'pergunta', 'nota', 'midia'];

/**
 * O nome com que a pessoa conhece cada bloco: o rótulo do tipo e, nos blocos de texto, o começo do texto ("Pergunta “Qual é o seu nome?”").
 * Blocos de mesmo nome ganham "(1º)", "(2º)"… na ordem do grafo. `labelOf(type)` é o rótulo do tipo.
 *
 * @returns {Map<string, string>} id do bloco -> nome
 */
export function blockNames(nodes, labelOf) {
    const base = (node) => {
        const label = labelOf(node.type);
        const line = NAMED_BY_TEXT.includes(node.type) ? previewOf(node.type, node.data)[0] : null;

        if (!line || line === '(sem texto)') return label;

        return `${label} “${line.length > 32 ? `${line.slice(0, 31)}…` : line}”`;
    };
    const names = (nodes ?? []).map((node) => [node.id, base(node)]);
    const seen = new Map();

    return new Map(
        names.map(([id, name]) => {
            const total = names.filter(([, other]) => other === name).length;
            const index = (seen.get(name) ?? 0) + 1;
            seen.set(name, index);

            return [id, total > 1 ? `${name} (${index}º)` : name];
        }),
    );
}

/**
 * "<id>: mensagem" vira "<nome do bloco>: mensagem"; erro que não cita um bloco do canvas fica como veio. O erro de saída sem
 * ligação ("saída \"true\" sem ligação.") cita a saída pelo rótulo que está no canvas (`portLabel(id, porta)`), não pela chave interna.
 */
export function errorText(error, names, portLabel = () => undefined) {
    const text = String(error);
    const cut = text.indexOf(': ');
    const id = cut === -1 ? '' : text.slice(0, cut);
    const name = names.get(id);

    if (name === undefined) return text;

    const open = text.slice(cut + 2).match(/^saída "(.*)" sem ligação\.$/);

    if (!open) return `${name}${text.slice(cut)}`;

    const label = portLabel(id, open[1]);

    return `${name}: falta ligar a saída ${label ? `“${label}”` : 'do bloco'}.`;
}

/** Os blocos a que um bloco pode ser ligado pelo painel ("Ligar a…"): todos, menos ele mesmo e o Início (que não tem entrada). */
export function linkChoices(nodes, names, id) {
    return (nodes ?? []).filter((node) => node.id !== id && node.type !== 'inicio').map((node) => ({ id: node.id, name: names.get(node.id) ?? node.id }));
}

const DIRECTIONS = (dx, dy) => (dx < 0 ? 'para a esquerda' : dx > 0 ? 'para a direita' : dy < 0 ? 'para cima' : 'para baixo');

/** O que o leitor de tela ouve quando o bloco se move pelas setas. */
export function moveText(name, dx, dy) {
    return `Bloco ${name} movido ${DIRECTIONS(dx, dy)}.`;
}

/** Algum bloco tem posição (`x` e `y` numéricos, `0` inclusive). Grafo de modelo vem sem nenhuma: o editor o organiza ao abrir. */
export function hasPositions(nodes) {
    return (nodes ?? []).some((n) => Number.isFinite(n.x) && Number.isFinite(n.y));
}

const COL = 340;
const ROW = 150;

/**
 * Posições em camadas, da esquerda para a direita. A camada é o caminho mais longo desde o Início (laços ignorados);
 * blocos sem caminho vão para a última camada + 1.
 * shortcut: não minimiza cruzamentos de linhas, só ordena pela ordem em que os blocos aparecem como destino; trocar por um layout de grafos se ficar feio.
 */
export function arrange(nodes, edges) {
    const ids = new Set(nodes.map((n) => n.id));
    const out = new Map(nodes.map((n) => [n.id, []]));
    const order = [];

    for (const e of edges) {
        if (!ids.has(e.from) || !ids.has(e.to)) continue;
        out.get(e.from).push(e.to);
        order.push(e.to);
    }

    const start = (nodes.find((n) => n.type === 'inicio') ?? nodes[0])?.id;
    const state = new Map(); // 1 = na pilha, 2 = terminado
    const forward = new Map(nodes.map((n) => [n.id, []]));
    const post = [];

    // DFS iterativa: descarta as arestas de retorno (laços) e guarda a ordem de término para relaxar as camadas.
    if (start !== undefined) {
        const stack = [[start, 0]];
        state.set(start, 1);

        while (stack.length) {
            const frame = stack[stack.length - 1];
            const next = out.get(frame[0])[frame[1]++];

            if (next === undefined) {
                state.set(frame[0], 2);
                post.push(frame[0]);
                stack.pop();
            } else if (!state.has(next)) {
                forward.get(frame[0]).push(next);
                state.set(next, 1);
                stack.push([next, 0]);
            } else if (state.get(next) === 2) {
                forward.get(frame[0]).push(next);
            }
        }
    }

    const layer = new Map();

    for (const id of post.reverse()) {
        layer.set(id, layer.get(id) ?? 0);
        for (const to of forward.get(id)) layer.set(to, Math.max(layer.get(to) ?? 0, layer.get(id) + 1));
    }

    const last = Math.max(-1, ...layer.values());
    const rank = new Map();
    for (const id of order) if (!rank.has(id)) rank.set(id, rank.size);
    const indexOf = new Map(nodes.map((n, i) => [n.id, i]));
    const layerOf = (id) => layer.get(id) ?? last + 1;
    const sorted = [...nodes].sort(
        (a, b) => layerOf(a.id) - layerOf(b.id) || (rank.get(a.id) ?? Infinity) - (rank.get(b.id) ?? Infinity) || indexOf.get(a.id) - indexOf.get(b.id),
    );
    const rows = new Map();
    const positions = {};

    for (const n of sorted) {
        const l = layerOf(n.id);
        const row = rows.get(l) ?? 0;
        rows.set(l, row + 1);
        positions[n.id] = { x: l * COL, y: row * ROW };
    }

    return positions;
}

/**
 * O caminho da ligação entre a saída `start` e a entrada `end` (pontos no espaço do canvas): curva de Bézier com tangentes
 * horizontais, que termina `gap` antes da bolinha de entrada para a seta aparecer, e com folga mínima para a ligação curta (ou
 * a que volta) não ficar rígida.
 */
export function connectionPath(start, end, gap = 9) {
    if (!start || !end) return '';

    const endX = end.x - gap;
    const reach = Math.max(Math.abs(endX - start.x) * 0.5, 70);

    return `M ${start.x} ${start.y} C ${start.x + reach} ${start.y}, ${endX - reach} ${end.y}, ${endX} ${end.y}`;
}

/** A posição do menu (canto superior esquerdo) puxada para dentro da tela, com margem; maior que a tela, fica no canto. */
export function clampToViewport(x, y, width, height, viewWidth, viewHeight, margin = 8) {
    return {
        x: Math.max(margin, Math.min(x, viewWidth - width - margin)),
        y: Math.max(margin, Math.min(y, viewHeight - height - margin)),
    };
}

/** O texto dos blocos tem 12 px: com 0,9 fica em 10,8 px, o menor que ainda se lê em 1280×720. Abaixo disso o fluxo inteiro vira mancha. */
export const MIN_FIT_ZOOM = 0.9;

/** O zoom do enquadramento, nunca abaixo do piso legível (fluxo que cabe com folga mantém o zoom que o enquadramento deu). */
export function fitScale(zoomedTo, min = MIN_FIT_ZOOM) {
    return Math.max(zoomedTo, min);
}

/** O `scale` do `zoomAt` (0,9 = folga de 5% por lado) reduzido para o fluxo caber na altura livre abaixo da barra (`inset` px). */
export function insetScale(height, inset, base = 0.9) {
    return height > inset ? base * (1 - inset / height) : base;
}

/**
 * Onde pôr o canvas (translate absoluto) para o bloco Início ficar a `margin` px do canto no zoom `k`; sem Início, o bloco mais ao
 * canto (menor x e menor y); sem blocos, só a margem. `insetTop` é a altura coberta no topo (barra flutuante).
 *
 * @param {{type: string, x: number, y: number}[]} positions posições dos blocos em coordenadas do grafo
 */
export function anchorTranslate(positions, k, insetTop = 0, margin = 24) {
    const start = positions.find((p) => p.type === 'inicio');
    const x = start ? start.x : positions.length ? Math.min(...positions.map((p) => p.x)) : 0;
    const y = start ? start.y : positions.length ? Math.min(...positions.map((p) => p.y)) : 0;

    return { x: margin - x * k, y: insetTop + margin - y * k };
}

/**
 * O que fazer depois do `zoomAt`, que deixou o canvas em zoom `k` e translate (`x`, `y`): se `k` ficou abaixo do piso, `scale` sobe
 * ao piso e o Início é ancorado; senão `scale` = `k` e o fluxo só desce meia barra (`inset`), centrando-se na parte livre.
 *
 * @param {() => {type: string, x: number, y: number}[]} positions função que devolve as posições dos blocos; só é chamada quando ancora o Início
 * @returns {{scale: number, x: number, y: number}} `scale` diferente de `k` pede também `zoom(scale)` antes do translate
 */
export function fitPlan({ k, x, y, inset, positions }) {
    const scale = fitScale(k);

    return scale === k ? { scale, x, y: y + inset / 2 } : { scale, ...anchorTranslate(positions(), scale, inset) };
}

/** Cópia do bloco para o ponto 40 px abaixo e à direita, sem ligações; o Início não se duplica. */
export function duplicate(node, id) {
    if (node.type === 'inicio') return null;

    return { id, type: node.type, x: node.x + 40, y: node.y + 40, data: structuredClone(node.data ?? {}) };
}

/** Pilhas de desfazer/refazer de instantâneos em texto. `push` guarda o estado ANTES de uma mudança. */
export class History {
    #undo = [];
    #redo = [];

    constructor(limit = 50) {
        this.limit = limit;
    }

    push(snapshot) {
        if (this.#undo.at(-1) === snapshot) return;

        this.#undo.push(snapshot);
        if (this.#undo.length > this.limit) this.#undo.shift();
        this.#redo = [];
    }

    undo(current) {
        if (!this.#undo.length) return null;

        this.#redo.push(current);

        return this.#undo.pop();
    }

    redo(current) {
        if (!this.#redo.length) return null;

        this.#undo.push(current);

        return this.#redo.pop();
    }

    canUndo() {
        return this.#undo.length > 0;
    }

    canRedo() {
        return this.#redo.length > 0;
    }
}
