import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import test from 'node:test';
import { Scope } from 'rete';

// O editor de verdade (Alpine e canvas) sobre o Rete real; só as bibliotecas que desenham no navegador são dublês.
const DRAWING = ['rete-area-plugin', 'rete-connection-plugin', '@retejs/lit-plugin', 'rete-minimap-plugin', 'rete-render-utils', 'lit', 'lit/directives/unsafe-svg.js'];
const DOUBLES = `
class Plugin extends globalThis.ReteScope { constructor() { super('dublê'); } addPreset() {} }
export class AreaPlugin extends Plugin {
    nodeViews = new Map();
    area = { transform: { x: 0, y: 0, k: 1 }, translate: async () => {}, zoom: async () => {} };
    async translate(id, position) { this.nodeViews.set(id, { position }); await this.emit({ type: 'nodetranslated', data: { id, position } }); }
    async update() {}
}
export { Plugin as ConnectionPlugin, Plugin as LitPlugin, Plugin as MinimapPlugin };
export const AreaExtensions = { selector() {}, accumulateOnCtrl() {}, selectableNodes: () => ({ select: async () => {} }), simpleNodesOrder() {}, restrictor() {}, zoomAt: async () => {} };
export const Presets = { classic: { setup() {} }, minimap: { setup() {} } };
export class LitElement {}
export const getDOMSocketPosition = () => {}, css = () => {}, html = () => {}, unsafeSVG = () => {};
`;

registerHooks({
    resolve: (name, context, next) => (DRAWING.includes(name) ? { url: 'duble:' + name, shortCircuit: true } : next(name, context)),
    load: (url, context, next) => (url.startsWith('duble:') ? { format: 'module', source: DOUBLES, shortCircuit: true } : next(url, context)),
});

const pageListeners = {};
let flowEditor;

globalThis.ReteScope = Scope;
globalThis.customElements = { get() {}, define() {} };
globalThis.document = { addEventListener() {}, activeElement: null };
globalThis.window = {
    Alpine: { data: (name, factory) => (flowEditor = factory) },
    matchMedia: () => ({ matches: true }),
    history: { state: {} },
    location: { href: 'http://localhost/automacao/1' },
    addEventListener: (type, listener) => (pageListeners[type] = listener),
    removeEventListener: (type) => delete pageListeners[type],
};
await import('../../resources/js/flow-editor.js');

const settle = () => new Promise((resolve) => setTimeout(resolve, 5));
const flow = (texto) => ({
    nodes: [
        { id: 'i', type: 'inicio', x: 0, y: 0, data: {} },
        { id: 'm', type: 'mensagem', x: 300, y: 0, data: { texto } },
    ],
    edges: [{ from: 'i', port: 'out', to: 'm' }],
});

/** Abre a tela com o servidor (`$wire`) dado e espera o canvas montar. */
async function open(wire) {
    const canvasListeners = {};
    const canvas = {
        style: { setProperty() {} },
        clientHeight: 800,
        focus() {},
        addEventListener: (type, listener) => (canvasListeners[type] = listener),
    };
    const screen = flowEditor(wire);
    let { dirty } = screen;
    let onDirty;

    Object.defineProperty(screen, 'dirty', { get: () => dirty, set: (value) => onDirty((dirty = value)) });
    Object.assign(screen, {
        $el: { dataset: { config: JSON.stringify({ sectors: [], tags: [], users: [], versions: [], state: 'Rascunho', unpublished: false, messages: [], variables: [], graph: flow('Olá') }) } },
        $refs: { canvas },
        $nextTick: (callback) => queueMicrotask(callback),
        $dispatch() {},
        $watch: (key, callback) => (onDirty = callback),
    });
    screen.init();

    while (screen.loading) {
        await settle();
    }

    assert.equal(screen.failed, false);

    return {
        screen,
        async focus(nodeId) {
            canvasListeners.focusin({ target: { classList: { contains: () => true }, dataset: { nodeId } } });
            await settle();
        },
        /** Tenta sair da tela; diz se o aviso de alterações não salvas a segurou. */
        leaveIsBlocked() {
            let blocked = false;

            pageListeners['livewire:navigate']?.({ detail: { url: 'http://localhost/inbox' }, preventDefault: () => (blocked = true) });

            return blocked;
        },
    };
}

const write = (screen, texto) => {
    screen.selected.data.texto = texto;
    screen.apply();
};

test('o que muda durante o envio continua como alteração não salva', async () => {
    const edits = [
        [null, false],
        [(screen) => write(screen, 'Durante o envio'), true],
        [(screen) => screen.setMessage('rodape_sair', 'Durante o envio'), true],
    ];

    for (const action of ['save', 'publish']) {
        for (const [edit, unsaved] of edits) {
            let reply;
            const send = () => new Promise((resolve) => (reply = resolve));
            const { screen, focus, leaveIsBlocked } = await open({ saveDraft: send, publish: send });

            await focus('m');
            write(screen, 'Antes do envio');

            const sending = screen[action]();

            edit?.(screen);
            await settle();
            reply({ ok: true, saved: true, unpublished: false, version: 1, versions: [] });
            await sending;

            assert.equal(screen.dirty, unsaved, action);
            assert.equal(leaveIsBlocked(), unsaved, action);
        }
    }
});

test('restaurar uma versão confere de novo os erros do rascunho anterior', async () => {
    const { screen } = await open({
        publish: async () => ({ ok: false, saved: true, unpublished: true, errors: ['m: escreva o texto'] }),
        restore: async () => ({ ok: true, graph: flow('Versão 1'), unpublished: false }),
        checkDraft: async (graph) => ({ ok: true, errors: graph.nodes[1].data.texto === 'Versão 1' ? [] : ['m: escreva o texto'] }),
    });

    await screen.publish();
    assert.deepEqual(screen.errors, ['m: escreva o texto']);

    await screen.restore(1);
    assert.deepEqual(screen.errors, []);
});

test('depois de restaurar uma versão, o foco volta a selecionar o bloco que estava selecionado', async () => {
    const { screen, focus } = await open({ restore: async () => ({ ok: true, graph: flow('Versão 1'), unpublished: false }) });

    await focus('m');
    await screen.restore(1);
    assert.equal(screen.selected, null);

    await focus('m');
    assert.equal(screen.selected?.data.texto, 'Versão 1');
});
