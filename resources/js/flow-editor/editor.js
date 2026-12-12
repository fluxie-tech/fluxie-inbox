// O canvas do workflow, feito com Rete.js. Carregado sob demanda (import dinâmico em flow-editor.js): só a tela do editor paga por ele.
//
// O estado verdadeiro é o grafo (serialize.js); o canvas só o desenha. Cada bloco guarda `type` e `data`, e as portas de
// saída vêm de `outputsFor`, as mesmas que o servidor exige ligadas ao publicar.

import { ClassicPreset, NodeEditor } from 'rete';
import { AreaExtensions, AreaPlugin } from 'rete-area-plugin';
import { ConnectionPlugin, Presets as ConnectionPresets } from 'rete-connection-plugin';
import { LitPlugin, Presets as LitPresets } from '@retejs/lit-plugin';
import { MinimapPlugin } from 'rete-minimap-plugin';
import { getDOMSocketPosition } from 'rete-render-utils';
import { LitElement, css, html } from 'lit';
import { unsafeSVG } from 'lit/directives/unsafe-svg.js';
import { History, ICONS, arrange, categoryOf, connectionPath, duplicate, hasPositions, insetScale, openingView, previewOf } from './appearance.js';
import { BLOCKS, defaultData, outputsFor } from './nodes.js';
import { fromGraph, toGraph } from './serialize.js';

const socket = new ClassicPreset.Socket('fluxo');
const NUDGE = 10;
const NUDGE_BIG = 50;
const CHANGES = ['nodecreated', 'noderemoved', 'connectioncreated', 'connectionremoved'];

class FlowNode extends ClassicPreset.Node {
    constructor(id, type, data, lookups) {
        super(BLOCKS[type]?.label ?? type);
        this.id = id;
        this.type = type;
        this.data = data;
        this.width = 230;
        this.invalid = false;
        this.active = false; // o bloco em que a conversa de teste está
        this.preview = [];
        this.refreshPreview(lookups);

        if (type !== 'inicio') {
            this.addInput('in', new ClassicPreset.Input(socket, ''));
        }

        this.syncOutputs();
    }

    /** Deixa as saídas iguais às portas do bloco; devolve as que sumiram (para o chamador apagar as ligações). */
    syncOutputs() {
        const wanted = outputsFor(this.type, this.data);
        const removed = Object.keys(this.outputs).filter((key) => !wanted.some((o) => o.port === key));

        removed.forEach((key) => this.removeOutput(key));
        wanted.forEach(({ port, label }) => {
            if (this.outputs[port]) {
                this.outputs[port].label = label;
            } else {
                // Uma ligação por porta: cada saída leva a um só destino.
                this.addOutput(port, new ClassicPreset.Output(socket, label, false));
            }
        });

        this.height = 56 + this.preview.length * 18 + wanted.length * 28;

        return removed;
    }

    refreshPreview(lookups) {
        this.preview = previewOf(this.type, this.data, lookups);
    }
}

/** O desenho do bloco: cabeçalho com ícone e cor da categoria, prévia do conteúdo e uma linha por porta de saída. */
function nodeTemplate(node, emit) {
    const socket = (side, key, payload) => html`<span class="flow-socket flow-socket-${side}"><rete-ref .data=${{ type: 'socket', side, key, nodeId: node.id, payload }} .emit=${emit}></rete-ref></span>`;
    const inputs = Object.entries(node.inputs).map(([key, input]) => (input ? socket('input', key, input.socket) : null));
    const outputs = Object.entries(node.outputs).map(([key, output]) => (output ? html`<div class="flow-out" data-testid=${`output-${key}`}><span class="flow-out-label">${output.label}</span>${socket('output', key, output.socket)}</div>` : null));

    // Inválido e em execução também ganham ícone no cabeçalho (nome acessível próprio): o estado não depende só da cor da borda.
    const state = node.invalid ? ['invalid', 'alert', 'Bloco com problema'] : node.active ? ['active', 'running', 'Em execução'] : null;

    // Alcançável pelo teclado (WCAG 2.1.1): o bloco é um botão com nome (tipo, conteúdo e estado); Enter, Delete e setas vêm do `keydown` do canvas (createEditor).
    const name = [node.label, ...node.preview, state?.[2]].filter(Boolean).join('. ');

    return html`<div data-node-id=${node.id} class="flow-node ${node.selected ? 'is-selected' : ''} ${node.invalid ? 'is-invalid' : ''} ${node.active ? 'is-active' : ''}" data-category=${categoryOf(node.type)} data-testid="node" tabindex="0" role="button" aria-label=${name} aria-pressed=${node.selected ? 'true' : 'false'} aria-describedby="flow-keys-help">
        <div class="flow-head">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${unsafeSVG(ICONS[BLOCKS[node.type]?.icon] ?? '')}</svg>
            <span class="flow-title" data-testid="title">${node.label}</span>
            ${state ? html`<svg class="flow-state flow-state-${state[0]}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label=${state[2]}>${unsafeSVG(ICONS[state[1]])}</svg>` : null}
            ${inputs}
        </div>
        <div class="flow-body">${node.preview.map((line) => html`<p>${line}</p>`)}</div>
        ${outputs}
    </div>`;
}

// A espessura acompanha o zoom (`--flow-zoom`, posta no canvas): 2 px no canvas e nunca menos de 1,6 px na tela. A cor é `ink-3` (a `line-strong` fica em 1,4:1 sobre o canvas, abaixo dos 3:1 da WCAG 1.4.11); a ligação do bloco selecionado vai em `accent-content`.
const CONNECTION_CSS = `
    .flow-conn { position: absolute; overflow: visible !important; width: 9999px; height: 9999px; pointer-events: none; color: var(--color-ink-3, #78716c); }
    .flow-conn-line { fill: none; stroke: currentColor; stroke-width: max(2px, calc(1.6px / var(--flow-zoom, 1))); stroke-linecap: round; transition: stroke 0.12s; }
    .flow-conn-hit { fill: none; stroke: transparent; stroke-width: max(16px, calc(10px / var(--flow-zoom, 1))); pointer-events: stroke; }
    .flow-conn:hover, .flow-conn.is-selected { color: var(--color-accent-content, #27272a); }
`;

// A bolinha também vive em shadow DOM (dentro de <rete-socket>): a cor da categoria chega por variável CSS herdada.
const SOCKET_CSS = `
    .dot { box-sizing: border-box; width: 14px; height: 14px; border-radius: 50%; border: 2px solid var(--color-surface, #fff); background: var(--flow-cat, #0f766e); box-shadow: 0 0 0 1px var(--flow-cat, #0f766e); cursor: crosshair; transition: transform 0.1s; }
    .dot:hover { transform: scale(1.35); background: var(--color-accent, #27272a); }
`;
const socketTemplate = () => html`<style>${SOCKET_CSS}</style><div class="dot"></div>`;

// O minimapa também vive em shadow DOM e nasce no canto inferior direito: aqui ele vai para o inferior esquerdo, nas cores do tema (variáveis herdadas).
const Minimap = customElements.get('rete-minimap');

if (Minimap && !Minimap.elementStyles.some((s) => s.cssText?.includes('flow-minimap'))) {
    Minimap.elementStyles = [...Minimap.elementStyles, css`/* flow-minimap */ .minimap { right: auto; left: 16px; bottom: 16px; pointer-events: auto; background: color-mix(in srgb, var(--color-surface) 85%, transparent); border: 1px solid var(--color-line-strong); border-radius: var(--radius-md); }`];
}

// Elemento próprio porque o Rete só atualiza (seleção, erro, prévia) as propriedades de um elemento já montado, nunca um template solto.
class FlowNodeElement extends LitElement {
    static properties = {
        data: { attribute: false, hasChanged: () => true }, // o mesmo objeto, mutado pelo Rete: sempre redesenha
        emit: { attribute: false },
    };

    // Sem shadow DOM: o CSS global do editor (.flow-*) vale aqui dentro.
    createRenderRoot() {
        return this;
    }

    render() {
        return nodeTemplate(this.data, this.emit);
    }
}

if (!customElements.get('flow-node')) {
    customElements.define('flow-node', FlowNodeElement);
}

/** A linha: o traço que o Rete calcula, com uma faixa invisível mais larga para o mouse acertar e uma seta no fim. */
function connectionTemplate({ start, end, path }, connection) {
    const d = connectionPath(start, end) || path;

    // A linha vive no shadow DOM do wrapper do Rete: o CSS global não chega aqui, então o estilo vai junto.
    return html`<style>${CONNECTION_CSS}</style><svg class="flow-conn ${connection?.selected ? 'is-selected' : ''}" data-testid="connection">
        <defs><marker id="flow-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="9" markerHeight="9" markerUnits="userSpaceOnUse" orient="auto"><path d="M0 1L10 5L0 9z" fill="currentColor"/></marker></defs>
        <path class="flow-conn-hit" d=${d}/>
        <path class="flow-conn-line" d=${d} marker-end="url(#flow-arrow)"/>
    </svg>`;
}

export async function createEditor(container, graph, hooks) {
    const editor = new NodeEditor();
    const area = new AreaPlugin(container);
    const connection = new ConnectionPlugin();
    const render = new LitPlugin();
    const selector = AreaExtensions.selector();
    // Ouve o Ctrl/Cmd no `document`: `destroy()` o solta (sem isso, cada ida e volta pelo wire:navigate deixava mais dois ouvintes).
    const accumulating = AreaExtensions.accumulateOnCtrl();
    const selection = AreaExtensions.selectableNodes(area, selector, { accumulating });
    let loading = false;
    let history = new History();
    let last = ''; // o último estado guardado no histórico (nós e ligações; as mensagens do bot ficam de fora)
    let timer = null;
    let current = null; // o bloco selecionado (suas ligações ficam em destaque)
    const newId = () => `n${Date.now().toString(36)}${Math.floor(Math.random() * 1296).toString(36)}`;
    const snapshot = () => JSON.stringify(api.getGraph());
    const announce = () => hooks.onHistory?.({ canUndo: history.canUndo(), canRedo: history.canRedo() });

    /** Guarda o estado anterior no histórico se algo mudou desde o último registro. */
    const commit = () => {
        clearTimeout(timer);

        // Com o canvas sendo redesenhado o grafo está pela metade: gravar agora corromperia o histórico.
        if (loading) {
            return;
        }

        const now = snapshot();

        if (now !== last) {
            history.push(last);
            last = now;
            announce();
        }
    };

    const lookups = hooks.lookups ?? {};

    render.addPreset(
        LitPresets.classic.setup({
            socketPositionWatcher: getDOMSocketPosition({ offset: (position) => position }),
            customize: {
                node: (data) => ({ emit }) => html`<flow-node .data=${data.payload} .emit=${emit}></flow-node>`,
                connection: (data) => (props) => connectionTemplate(props, data.payload),
                socket: () => socketTemplate,
            },
        }),
    );
    connection.addPreset(ConnectionPresets.classic.setup());
    editor.use(area);
    area.use(connection);
    area.use(render);
    AreaExtensions.simpleNodesOrder(area);
    AreaExtensions.restrictor(area, { scaling: { min: 0.15, max: 2.5 } });

    // O minimapa é um extra: se não carregar, o editor abre do mesmo jeito.
    try {
        render.addPreset(LitPresets.minimap.setup({ size: 180 }));
        area.use(new MinimapPlugin({ boundViewport: true }));
    } catch (error) {
        console.warn('Minimapa indisponível', error);
    }

    const changed = () => {
        if (!loading) {
            hooks.onChange?.();
            clearTimeout(timer);
            timer = setTimeout(commit, 300);
        }
    };

    editor.addPipe((context) => {
        if (context.type === 'connectioncreated') {
            // Uma saída só leva a um destino: a ligação nova substitui a antiga da mesma porta.
            const made = context.data;
            const stale = editor.getConnections().filter((c) => c.id !== made.id && c.source === made.source && c.sourceOutput === made.sourceOutput);

            stale.forEach((c) => queueMicrotask(() => editor.removeConnection(c.id)));

            if (current !== null && (made.source === current || made.target === current)) {
                made.selected = true;
                queueMicrotask(() => area.update('connection', made.id));
            }
        }

        if (CHANGES.includes(context.type)) {
            changed();
        }

        return context;
    });

    area.addPipe((context) => {
        if (context.type === 'nodepicked') {
            highlight(context.data.id);
            hooks.onSelect?.(describe(editor.getNode(context.data.id)));
        } else if (context.type === 'zoomed' || context.type === 'translated') {
            // O fundo pontilhado acompanha o zoom e o arrasto do canvas.
            const { x, y, k } = area.area.transform;

            container.style.backgroundSize = `${24 * k}px ${24 * k}px`;
            container.style.setProperty('--flow-zoom', String(k));
            container.style.backgroundPosition = `${x}px ${y}px`;
        } else if (context.type === 'nodetranslated') {
            changed();
        } else if (context.type === 'pointerdown' && context.data.event.target === container) {
            highlight(null);
            hooks.onSelect?.(null);
        }

        return context;
    });

    /** As ligações do bloco selecionado (nenhum, se `id` for nulo) ficam em destaque. */
    async function highlight(id) {
        current = id;

        for (const c of editor.getConnections()) {
            const on = id !== null && (c.source === id || c.target === id);

            if (Boolean(c.selected) !== on) {
                c.selected = on;
                await area.update('connection', c.id);
            }
        }
    }

    const describe = (node) => (node ? { id: node.id, type: node.type, data: structuredClone(node.data) } : null);

    /** Seleciona o bloco (painel e ligações em destaque) sem mexer no zoom. */
    async function pick(id) {
        const node = editor.getNode(id);

        if (node && current !== id) {
            await selection.select(id, false);
            highlight(id);
            hooks.onSelect?.(describe(node));
        }
    }

    async function draw(source, { fit = true } = {}) {
        loading = true;

        try {
            await drawNodes(source);
        } finally {
            loading = false;
        }

        if (fit) {
            await fitView(true);
        }
    }

    /** Enquadra o fluxo todo na parte do canvas que a barra flutuante não cobre; com `legible` (ao abrir), zoom pequeno demais vira 0,7 com o Início no canto. */
    async function fitView(legible = false) {
        // A barra flutuante cobre o topo do canvas (altura varia se quebrar linha): mede-se, não se fixa.
        const toolbar = container.parentElement?.querySelector('[role="toolbar"]');
        const inset = toolbar ? toolbar.offsetTop + toolbar.offsetHeight : 0;

        await AreaExtensions.zoomAt(area, editor.getNodes(), { scale: insetScale(container.clientHeight, inset) });

        // O `zoomAt` centra no canvas todo: desce meia barra para centrar na parte livre.
        const { x, y } = area.area.transform;

        await area.area.translate(x, y + inset / 2);

        if (legible) {
            const start = editor.getNodes().find((n) => n.type === 'inicio');
            const position = start && area.nodeViews.get(start.id)?.position;
            const view = position ? openingView({ k: area.area.transform.k, x: area.area.transform.x, y: area.area.transform.y }, position, inset) : null;

            if (view && view.k !== area.area.transform.k) {
                area.area.transform.x = view.x;
                area.area.transform.y = view.y;
                await area.area.zoom(view.k, 0, 0);
            }
        }
    }

    async function drawNodes(source) {
        await editor.clear();

        const { nodes, connections } = fromGraph(source);

        for (const n of nodes) {
            const node = new FlowNode(n.id, n.type, n.data, lookups);

            await editor.addNode(node);
            await area.translate(node.id, { x: n.x, y: n.y });
        }

        for (const c of connections) {
            const from = editor.getNode(c.source);
            const to = editor.getNode(c.target);

            if (from && to && from.outputs[c.sourceOutput] && to.inputs.in) {
                await editor.addConnection(new ClassicPreset.Connection(from, c.sourceOutput, to, 'in'));
            }
        }
    }

    /** Troca o conteúdo do canvas por `source` e recomeça o histórico. */
    async function load(source) {
        await draw(source);
        if (!hasPositions(source?.nodes)) await api.organize();
        history = new History();
        last = snapshot();
        announce();
    }

    /** Volta (ou avança) para um estado do histórico sem fechar o enquadramento atual. */
    async function restore(state) {
        await draw(JSON.parse(state), { fit: false });
        last = state;
        current = null;
        hooks.onSelect?.(null);
        hooks.onChange?.();
        announce();
    }

    const api = {
        getGraph() {
            const nodes = editor.getNodes().map((node) => {
                const position = area.nodeViews.get(node.id)?.position ?? { x: 0, y: 0 };

                return { id: node.id, type: node.type, x: position.x, y: position.y, data: node.data };
            });

            return toGraph(nodes, editor.getConnections());
        },

        load,

        /** Cria o bloco no ponto da tela dado (clique direito) ou, sem ponto, perto do centro do canvas; `data` troca os dados iniciais (atalhos da paleta). */
        async addNode(type, at = null, data = null) {
            const box = container.getBoundingClientRect();
            const { x, y, k } = area.area.transform;
            const id = newId();
            const node = new FlowNode(id, type, data ? structuredClone(data) : defaultData(type), lookups);
            const screen = at ? { x: at.x - box.left, y: at.y - box.top } : { x: box.width / 2 + Math.random() * 40 - 105, y: box.height / 2 + Math.random() * 40 - 60 };

            await editor.addNode(node);
            await area.translate(id, { x: (screen.x - x) / k, y: (screen.y - y) / k });
            await selection.select(id, false);
            highlight(id);
            hooks.onSelect?.(describe(node));

            return id;
        },

        /** Aplica os dados editados no painel; o menu muda de portas junto com as opções. */
        async updateData(id, data) {
            const node = editor.getNode(id);

            if (!node) {
                return;
            }

            node.data = data;
            node.invalid = false; // editar o bloco limpa a marca de erro até a próxima validação
            node.refreshPreview(lookups);
            const removed = node.syncOutputs();

            for (const c of editor.getConnections().filter((c) => c.source === id && removed.includes(c.sourceOutput))) {
                await editor.removeConnection(c.id);
            }

            await area.update('node', id);
            changed();
        },

        /** Aproxima (factor > 1) ou afasta (< 1) a partir do centro do canvas. */
        async zoomBy(factor) {
            const box = container.getBoundingClientRect();
            const { x, y, k } = area.area.transform;

            // O segundo e o terceiro argumento do Rete são o quanto a tela desliza, não o ponto do zoom: para firmar o centro, desliza (centro − posição) × (1 − fator).
            await area.area.zoom(k * factor, (box.width / 2 - x) * (1 - factor), (box.height / 2 - y) * (1 - factor));
        },

        async fit() {
            await fitView();
        },

        /** Arruma os blocos em camadas (ver `arrange`) e enquadra o resultado; conta como alteração do rascunho. */
        async organize() {
            const { nodes, edges } = this.getGraph();
            const positions = arrange(nodes, edges);

            for (const [id, position] of Object.entries(positions)) {
                await area.translate(id, position);
            }

            await fitView(true);
        },

        /** Marca em vermelho os blocos citados por erros de validação. */
        async setErrors(ids) {
            for (const node of editor.getNodes()) {
                const invalid = ids.has(node.id);

                if (node.invalid !== invalid) {
                    node.invalid = invalid;
                    await area.update('node', node.id);
                }
            }
        },

        /** Realça o bloco em que a conversa de teste está (nenhum, se `id` for nulo). */
        async setActive(id) {
            for (const node of editor.getNodes()) {
                const active = node.id === id;

                if (node.active !== active) {
                    node.active = active;
                    await area.update('node', node.id);
                }
            }
        },

        async removeNode(id) {
            const hadFocus = container.contains(document.activeElement);

            for (const c of editor.getConnections().filter((c) => c.source === id || c.target === id)) {
                await editor.removeConnection(c.id);
            }

            await editor.removeNode(id);
            current = null;
            hooks.onSelect?.(null);

            // O bloco apagado levava o foco: sem isto o teclado cairia no body.
            if (hadFocus || document.activeElement === document.body) {
                container.focus({ preventScroll: true });
            }
        },

        /** Move o bloco `dx`/`dy` px (no espaço do grafo); as ligações o seguem e conta como alteração. */
        async nudge(id, dx, dy) {
            const position = area.nodeViews.get(id)?.position;

            if (position) {
                await area.translate(id, { x: position.x + dx, y: position.y + dy });
            }
        },

        /** Liga a saída `port` do bloco `sourceId` ao bloco `targetId` (nulo desliga); uma saída leva a um só destino. */
        async connect(sourceId, port, targetId) {
            const from = editor.getNode(sourceId);
            const to = targetId ? editor.getNode(targetId) : null;

            if (!from?.outputs[port]) {
                return;
            }

            for (const c of editor.getConnections().filter((c) => c.source === sourceId && c.sourceOutput === port)) {
                await editor.removeConnection(c.id);
            }

            if (to?.inputs.in) {
                await editor.addConnection(new ClassicPreset.Connection(from, port, to, 'in'));
            }
        },

        async focus(id) {
            const node = editor.getNode(id);

            if (node) {
                await AreaExtensions.zoomAt(area, [node]);
                await selection.select(id, false);
                highlight(id);
                hooks.onSelect?.(describe(node));
            }
        },

        async undo() {
            if (loading) {
                return;
            }

            commit();

            const state = history.undo(last);

            if (state !== null) {
                await restore(state);
            }
        },

        async redo() {
            if (loading) {
                return;
            }

            commit();

            const state = history.redo(last);

            if (state !== null) {
                await restore(state);
            }
        },

        /** Copia o bloco (sem as ligações) para um pouco abaixo e à direita, e o seleciona. */
        async duplicateNode(id) {
            const node = editor.getNode(id);
            const position = area.nodeViews.get(id)?.position;
            const copy = node && position ? duplicate({ id, type: node.type, x: position.x, y: position.y, data: node.data }, newId()) : null;

            if (!copy) {
                return null;
            }

            const clone = new FlowNode(copy.id, copy.type, copy.data, lookups);

            await editor.addNode(clone);
            await area.translate(copy.id, { x: copy.x, y: copy.y });
            await selection.select(copy.id, false);
            highlight(copy.id);
            hooks.onSelect?.(describe(clone));

            return copy.id;
        },

        destroy() {
            clearTimeout(timer);
            accumulating.destroy();
            area.destroy();
        },
    };

    await load(graph);

    // Teclado nos blocos (os `.flow-node` são botões focáveis): o foco seleciona o bloco, Enter abre o painel dele, as setas o movem (Shift: 5x mais). Delete é do atalho do Alpine (flow-editor.js).
    container.tabIndex = -1;
    container.addEventListener('focusin', (event) => {
        if (event.target.classList?.contains('flow-node')) {
            pick(event.target.dataset.nodeId);
        }
    });
    container.addEventListener('keydown', (event) => {
        const el = event.target;

        if (!el.classList?.contains('flow-node') || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }

        const id = el.dataset.nodeId;
        const step = event.shiftKey ? NUDGE_BIG : NUDGE;
        const move = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[event.key];

        if (move) {
            event.preventDefault();
            api.nudge(id, ...move).then(() => hooks.onMove?.(id, ...move));
        } else if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            pick(id).then(() => hooks.onOpen?.(describe(editor.getNode(id))));
        }
    });

    // Clique direito: o menu é do Alpine; aqui só se diz onde e sobre qual bloco.
    container.addEventListener('contextmenu', (event) => {
        event.preventDefault();
        const nodeId = event.target.closest?.('.flow-node')?.dataset.nodeId ?? null;

        hooks.onContextMenu?.({ x: event.clientX, y: event.clientY, nodeId, type: nodeId ? editor.getNode(nodeId)?.type : null });
    });

    return api;
}
