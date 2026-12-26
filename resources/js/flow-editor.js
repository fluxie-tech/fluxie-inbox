// Alpine do editor de workflows (/automacao/{id}). O canvas (Rete) só é baixado quando a tela abre; o estado fica aqui
// e a gravação vai para o Livewire (`$wire`), que valida no servidor. Ver flow-editor/editor.js.

import { CATEGORIES, blockNames, categoryOf, clampToViewport, errorNodeIds, errorText, linkChoices, moveText } from './flow-editor/appearance.js';
import { BLOCKS, PALETTE_SHORTCUTS, outputsFor } from './flow-editor/nodes.js';
import { createLeaveGuard, planChoice } from './flow-editor/leave-guard.js';
import { messagesOf, withMessages } from './flow-editor/serialize.js';
import { DESKTOP, startWhenDesktop } from './flow-editor/viewport.js';
import { token, variableChoices } from './flow-editor/variables.js';
import { insertAt } from './composer-insert.js';
import { shown } from './shown.js';

// `Alpine.data()` vale antes e depois do `start`: com o Alpine já carregado (Livewire avaliado, mesmo no meio do start ou em navegação SPA) registra na hora; senão, espera o `alpine:init`.
const whenAlpineInit = (register) => (window.Alpine ? register() : document.addEventListener('alpine:init', register));

whenAlpineInit(() => {
    // Os dados da página (grafo, setores, etiquetas...) chegam em `data-config` (JSON) e não por argumento: o build CSP do Alpine não
    // tem `JSON.parse` nas expressões de atributo (ver tests/Unit/AlpineCspSubsetTest.php).
    window.Alpine.data('flowEditor', ($wire) => {
        // Fora do objeto reativo do Alpine: o canvas é grande e não deve virar proxy.
        let api = null;
        let config = null;
        let cancelWait = () => {};
        let gone = false; // a tela saiu (navegação SPA) antes de o canvas terminar de montar
        let guard = null; // aviso ao sair com mudança não salva (liga com `dirty`)
        let trigger = null; // quem tinha o foco quando o diálogo "Sair sem salvar?" abriu

        return {
            palette: [
                ...Object.entries(BLOCKS)
                    .filter(([, block]) => block.palette)
                    .map(([type, block]) => ({ key: type, type, label: block.label, data: null })),
                ...PALETTE_SHORTCUTS.map((shortcut) => ({ ...shortcut })),
            ]
                .map((item) => ({ ...item, category: categoryOf(item.type), group: CATEGORIES[categoryOf(item.type)].label }))
                .sort((a, b) => Object.keys(CATEGORIES).indexOf(a.category) - Object.keys(CATEGORIES).indexOf(b.category)),
            sectors: [],
            tags: [],
            users: [],
            versions: [],
            catalog: [],
            builtinVariables: [],
            variableList: [],
            messages: {},
            selected: null,
            errors: [],
            state: 'Rascunho', // Rascunho, Publicado ou Ativo (o mesmo selo da lista)
            unpublished: false, // o rascunho salvo difere da última versão publicada
            links: [], // as saídas do bloco selecionado e o destino de cada uma ("Ligar a…")
            choices: [], // os blocos a que ele pode ser ligado
            announcement: '', // o que o leitor de tela ouve (mover, ligar)
            status: '',
            dirty: false,
            busy: false,
            failed: false,
            ready: false, // o canvas (Rete) terminou de montar: até lá a tela mostra o esqueleto
            menu: null,
            canUndo: false,
            canRedo: false,
            panel: 'props', // `props` (propriedades do bloco) ou `test` (conversa de teste)
            clock: 'real', // `real`, `aberto` ou `fechado`: o "agora" do teste

            init() {
                config = JSON.parse(this.$el.dataset.config);
                this.sectors = config.sectors;
                this.tags = config.tags;
                this.users = config.users;
                this.versions = config.versions;
                this.state = config.state;
                this.unpublished = config.unpublished;
                this.catalog = config.messages;
                this.builtinVariables = config.variables;
                this.messages = messagesOf(config.graph);

                guard = createLeaveGuard({ win: window, isDirty: () => this.dirty, ask: () => this.askLeave() });
                this.$watch('dirty', (dirty) => (dirty ? guard.arm() : guard.disarm()));

                // Abaixo de 1024 px a tela mostra o aviso e o editor nem é iniciado; ao girar o tablet ele inicia sem recarregar.
                cancelWait = startWhenDesktop(window.matchMedia(DESKTOP), () => this.boot());
            },

            async boot() {
                try {
                    const { createEditor } = await import('./flow-editor/editor.js');

                    api = await createEditor(this.$refs.canvas, config.graph, {
                        onSelect: (node) => {
                            this.selected = node;
                            this.refreshVariables();
                            this.refreshLinks();
                        },
                        onChange: () => {
                            this.dirty = true;
                            this.refreshLinks();
                        },
                        onMove: (id, dx, dy) => this.announce(moveText(this.nameOf(id), dx, dy)),
                        onOpen: (node) => this.openPanel(node),
                        onHistory: (state) => Object.assign(this, state),
                        onContextMenu: (info) => {
                            this.menu = info;
                            this.$nextTick(async () => {
                                await shown(this.$refs.menu);
                                this.fitMenu();
                            });
                        },
                        lookups: { sectors: config.sectors, tags: config.tags, users: config.users },
                    });

                    if (gone) {
                        api.destroy();
                        api = null;

                        return;
                    }

                    this.ready = true;
                } catch (error) {
                    this.failed = true;
                    console.error(error);
                }
            },

            destroy() {
                gone = true;
                guard?.disarm();
                cancelWait();
                api?.destroy();
            },

            get loading() {
                return !this.ready && !this.failed;
            },

            // O que as telas leem do simulador (`$wire.sim`, nulo antes de começar): getters, porque o build CSP do Alpine não tem `?.` nem `??`.
            get hasSimErrors() {
                return ($wire.simErrors?.length ?? 0) > 0;
            },

            get simLog() {
                return $wire.sim?.log ?? [];
            },

            get simTrail() {
                return $wire.sim?.trail ?? [];
            },

            get simSession() {
                return $wire.sim?.session;
            },

            get simOutcome() {
                return $wire.sim?.outcome;
            },

            get simOutcomeText() {
                return this.simOutcome === 'fila' ? 'Desfecho: foi para a fila de atendimento.' : 'Desfecho: conversa encerrada pela Automação.';
            },

            // Menu de clique direito: posição (já puxada para dentro da tela por `fitMenu`).
            get menuStyle() {
                return this.menu ? `left:${this.menu.x}px;top:${this.menu.y}px` : '';
            },

            /** "Voltar ao padrão" só aparece se o workflow trocou o texto (e o rodapé escondido tem o próprio controle). */
            canResetMessage(key) {
                return key in this.messages && !(key === 'rodape_sair' && this.exitHintHidden());
            },

            messageText(key) {
                return this.messages[key] ?? '';
            },

            // Caixa de seleção: o `x-model` grava o valor primeiro, depois o bloco é atualizado.
            applyLater() {
                this.$nextTick(() => this.apply());
            },

            restoreVersion(id) {
                if (window.confirm('Copiar esta versão para o rascunho? O rascunho atual será substituído.')) {
                    this.restore(id);
                }
            },

            fields() {
                return (BLOCKS[this.selected?.type]?.fields ?? []).filter((field) => !field.when || Object.entries(field.when).every(([key, value]) => (this.selected.data[key] ?? false) === value));
            },

            blockLabel(type) {
                return BLOCKS[type]?.label ?? type;
            },

            /** O que o "Inserir variável" oferece: as embutidas e as respostas das perguntas do fluxo. Relido quando o select ganha foco (o grafo não é reativo). */
            refreshVariables() {
                this.variableList = variableChoices(this.builtinVariables, api?.getGraph().nodes ?? []).map((v) => ({ ...v, text: `${v.label} — ${token(v.key)}` }));
            },

            /** Escolheu uma variável no select: entra `{{chave}}` no cursor do campo (trocando a seleção) e o select volta ao título. */
            insertVariable(event, key) {
                const select = event.target;
                const field = select.closest('[data-variable-field]')?.querySelector('textarea');

                if (select.value === '' || !field) {
                    return;
                }

                const { value, caret } = insertAt(this.selected.data[key] ?? '', field.selectionStart, field.selectionEnd, token(select.value));

                this.selected.data[key] = value;
                this.apply();
                select.value = '';
                this.$nextTick(() => {
                    field.focus();
                    field.setSelectionRange(caret, caret);
                });
            },

            linesValue(key) {
                return (this.selected.data[key] ?? []).join('\n');
            },

            setLines(key, text) {
                this.selected.data[key] = text.split('\n').map((line) => line.trim()).filter((line) => line !== '');
                this.apply();
            },

            /** Texto próprio da mensagem; em branco volta ao padrão (a chave sai do grafo). */
            setMessage(key, value) {
                if (value.trim() === '') {
                    delete this.messages[key];
                } else {
                    this.messages[key] = value;
                }

                this.dirty = true;
            },

            resetMessage(key) {
                delete this.messages[key];
                this.dirty = true;
            },

            /** O rodapé do #sair é o único que pode sumir: texto vazio no grafo. */
            exitHintHidden() {
                return this.messages.rodape_sair === '';
            },

            toggleExitHint(hide) {
                if (hide) {
                    this.messages.rodape_sair = '';
                } else {
                    delete this.messages.rodape_sair;
                }

                this.dirty = true;
            },

            apply() {
                api?.updateData(this.selected.id, JSON.parse(JSON.stringify(this.selected.data)));

                // Só a pergunta cria variável: nos demais blocos a lista não muda a cada tecla.
                if (this.selected.type === 'pergunta') {
                    this.refreshVariables();
                }
            },

            // Depois de desfazer, refazer ou restaurar uma versão o grafo mudou: a lista de erros na tela (se há) é conferida de novo, sem gravar.
            async undo() {
                await api?.undo();
                await this.recheck();
            },

            async redo() {
                await api?.redo();
                await this.recheck();
            },

            async recheck() {
                if (this.errors.length === 0 || !api) {
                    return;
                }

                const result = await $wire.checkDraft(withMessages(api.getGraph(), this.messages));

                this.errors = result.errors ?? [];
                this.markErrors();
            },

            /** O erro com o nome do bloco no lugar do id interno ("n8x2k: saída…" vira "Pergunta “Qual…”: falta ligar a saída “Sim”"). */
            errorLabel(error) {
                const nodes = api?.getGraph().nodes ?? [];
                const portLabel = (id, port) => outputsFor(nodes.find((n) => n.id === id)?.type, nodes.find((n) => n.id === id)?.data).find((o) => o.port === port)?.label;

                return errorText(error, this.names(nodes), portLabel);
            },

            names(nodes) {
                return blockNames(nodes, (type) => BLOCKS[type]?.label ?? type);
            },

            nameOf(id) {
                return this.names(api?.getGraph().nodes ?? []).get(id) ?? id;
            },

            /** Diz ao leitor de tela o que aconteceu; limpa antes para repetir a mesma frase (várias setas) ser lida de novo. */
            announce(text) {
                this.announcement = '';
                this.$nextTick(() => (this.announcement = text));
            },

            /** As saídas do bloco selecionado com o destino de cada uma, lidas do grafo do canvas. */
            refreshLinks() {
                const graph = api?.getGraph();
                const node = graph?.nodes.find((n) => n.id === this.selected?.id);

                if (!node) {
                    this.links = [];
                    this.choices = [];

                    return;
                }

                const outputs = outputsFor(node.type, node.data);

                this.choices = linkChoices(graph.nodes, this.names(graph.nodes), node.id);
                this.links = outputs.map(({ port, label }) => ({
                    port,
                    title: label && outputs.length > 1 ? `Saída “${label}”: ligar a…` : 'Ligar a…',
                    target: graph.edges.find((e) => e.from === node.id && e.port === port)?.to ?? '',
                }));
            },

            /** "Ligar a…": liga a saída ao bloco escolhido (ou a desliga) e diz o resultado. */
            async connect(port, target) {
                await api.connect(this.selected.id, port, target || null);
                this.refreshLinks();
                this.announce(target ? `Ligado a ${this.nameOf(target)}.` : 'Ligação removida.');
            },

            /** Enter num bloco: mostra as propriedades dele e leva o foco ao primeiro campo. */
            openPanel(node) {
                this.selected = node;
                this.panel = 'props';
                this.refreshVariables();
                this.$nextTick(() => this.$el.querySelector('[data-flow-props] :is(textarea, input:not([type="checkbox"]), select)')?.focus());
            },

            duplicate(id) {
                api?.duplicateNode(id);
            },

            /** Depois de o menu aparecer, o puxa para dentro da tela (clique direito perto da borda). */
            fitMenu() {
                const el = this.$refs.menu;

                if (el && this.menu) {
                    const box = el.getBoundingClientRect();

                    this.menu = { ...this.menu, ...clampToViewport(this.menu.x, this.menu.y, box.width, box.height, window.innerWidth, window.innerHeight) };
                }
            },

            // Menu de clique direito: cada item age e fecha o menu.
            menuAdd(item) {
                api?.addNode(item.type, { x: this.menu.x, y: this.menu.y }, item.data);
                this.menu = null;
            },

            menuDuplicate() {
                this.duplicate(this.menu.nodeId);
                this.menu = null;
            },

            menuRemove() {
                api?.removeNode(this.menu.nodeId);
                this.menu = null;
            },

            /** Atalhos do canvas; em campo de texto a tecla é do campo. */
            shortcut(event) {
                const target = event.target;

                // Escondido (abaixo de 1024 px) o editor não age: nem apagar bloco nem desfazer.
                if (!window.matchMedia(DESKTOP).matches) {
                    return;
                }

                if (['INPUT', 'TEXTAREA', 'SELECT'].includes(target?.tagName) || target?.isContentEditable) {
                    return;
                }

                const mod = event.ctrlKey || event.metaKey;
                const key = event.key.toLowerCase();

                // Backspace com o foco num botão ou link da página não é "apagar o bloco" (Delete continua valendo em qualquer lugar).
                if (key === 'backspace' && target?.closest?.('button, a, summary, [role="button"], [role="menuitem"]')) {
                    return;
                }

                const movable = this.selected && this.selected.type !== 'inicio';

                if (!mod && (key === 'delete' || key === 'backspace') && movable) {
                    this.remove();
                } else if (mod && key === 'z' && !event.shiftKey) {
                    this.undo();
                } else if (mod && (key === 'y' || (key === 'z' && event.shiftKey))) {
                    this.redo();
                } else if (mod && key === 'd' && movable) {
                    this.duplicate(this.selected.id);
                } else {
                    return;
                }

                event.preventDefault();
            },

            zoom(factor) {
                api?.zoomBy(factor);
            },

            fit() {
                api?.fit();
            },

            organize() {
                api?.organize();
            },

            add(item) {
                api?.addNode(item.type, null, item.data);
            },

            remove() {
                if (this.selected && this.selected.type !== 'inicio') {
                    api.removeNode(this.selected.id);
                }
            },

            focus(error) {
                api?.focus(error.split(':')[0]);
            },

            /** Com problemas, o painel de propriedades (onde a lista mora) volta no lugar da conversa de teste. */
            showProblems() {
                if (this.errors.length > 0 && this.panel === 'test') {
                    this.closeTest();
                }
            },

            /** Pinta de vermelho os blocos citados pelos erros atuais (nenhum, se não há erro). */
            markErrors() {
                api?.setErrors(errorNodeIds(this.errors, api.getGraph().nodes.map((node) => node.id)));
            },

            async run(action) {
                this.busy = true;
                this.errors = [];
                this.markErrors();

                const draft = () => JSON.stringify(withMessages(api.getGraph(), this.messages));
                const sent = draft();

                try {
                    const result = await action(JSON.parse(sent));

                    // O canvas segue editável durante o envio: o que mudou depois dele ainda não foi gravado.
                    this.dirty = !result.saved || draft() !== sent;

                    return result;
                } finally {
                    this.busy = false;
                }
            },

            // Só some o aviso de alterações não salvas quando o servidor gravou (grafo recusado volta com `saved` falso e os erros).
            async save() {
                const result = await this.run((graph) => $wire.saveDraft(graph));

                this.unpublished = result.unpublished ?? this.unpublished;
                this.errors = result.errors ?? [];
                this.markErrors();
                this.showProblems();
                this.status = result.saved ? `Rascunho salvo às ${this.now()}.` : '';
            },

            askLeave() {
                trigger = guard.pressed ?? document.activeElement;
                this.$dispatch('modal-show', { name: 'leave-editor' });
            },

            /** O diálogo fecha por qualquer caminho (botão, Esc): sem saída pendente, não há o que fazer. */
            keepEditing() {
                if (!guard.stay()) {
                    return;
                }

                this.$dispatch('modal-close', { name: 'leave-editor' });
                this.$nextTick(() => (trigger?.isConnected ? trigger : this.$refs.canvas).focus());
            },

            leaveWithoutSaving() {
                this.finishLeave('discard');
            },

            async saveAndLeave() {
                try {
                    await this.save();
                } finally {
                    // Salvar que falha (419/500) deixa `dirty`: volta ao editor em vez de manter o diálogo aberto com a saída pendente.
                    this.finishLeave('save');
                }
            },

            finishLeave(choice) {
                if (planChoice({ choice, saved: !this.dirty }) === 'stay') {
                    this.keepEditing();

                    return;
                }

                this.$dispatch('modal-close', { name: 'leave-editor' });
                guard.leave();
            },

            /** HH:MM de agora, para dizer quando o rascunho foi gravado. */
            now() {
                return new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
            },

            async publish() {
                const result = await this.run((graph) => $wire.publish(graph));

                this.unpublished = result.unpublished ?? this.unpublished;
                this.errors = result.errors ?? [];
                this.markErrors();
                this.status = result.ok ? `Versão ${result.version} publicada.` : '';

                if (result.ok) {
                    this.versions = result.versions;
                    this.state = this.state === 'Rascunho' ? 'Publicado' : this.state;
                }

                this.showProblems();
            },

            // A conversa de teste vive no servidor (`$wire.sim`, só leitura aqui); o motor é o mesmo do bot, sem gravar nem enviar nada.
            async openTest() {
                this.panel = 'test';

                if (!$wire.sim?.session && !$wire.simErrors?.length) {
                    await this.testStart();
                }
            },

            closeTest() {
                this.panel = 'props';
                api?.setActive(null);
                this.markErrors();
            },

            /** Chama uma ação do simulador com o grafo do canvas (salvo ou não) e realça o bloco em que a conversa parou. */
            async testCall(action) {
                this.busy = true;

                try {
                    await action(withMessages(api.getGraph(), this.messages));
                } finally {
                    this.busy = false;
                }

                api?.setActive(this.testCurrent());
                this.markTestErrors();
            },

            /** Rascunho inválido no teste: os blocos citados ganham a borda de erro, como ao publicar (a lista fica no painel de teste). */
            markTestErrors() {
                const found = $wire.simErrors ?? [];

                if (found.length > 0 || this.errors.length === 0) {
                    api?.setErrors(errorNodeIds(found, api.getGraph().nodes.map((node) => node.id)));
                }
            },

            testStart() {
                return this.testCall((graph) => $wire.simStart(graph, this.clock));
            },

            testReply() {
                return this.testCall((graph) => $wire.simReply(graph, $wire.simText));
            },

            testSilence() {
                return this.testCall((graph) => $wire.simSilence(graph));
            },

            testWaiting() {
                return $wire.sim?.outcome == null && $wire.sim?.session?.waiting != null;
            },

            /** O bloco em que a conversa está esperando; terminada, o último que ela percorreu. */
            testCurrent() {
                const sim = $wire.sim;

                if (!sim?.session) {
                    return null;
                }

                return sim.outcome == null ? sim.session.node_id : (sim.trail.at(-1) ?? null);
            },

            testLabel(id) {
                const node = api?.getGraph().nodes.find((n) => n.id === id);

                return BLOCKS[node?.type]?.label ?? id;
            },

            testVars() {
                return Object.entries($wire.sim?.session?.vars ?? {})
                    .filter(([key]) => !key.startsWith('_'))
                    .map(([key, value]) => ({ key, value: String(value) }));
            },

            async restore(versionId) {
                const result = await $wire.restore(versionId);

                await api.load(result.graph);
                this.messages = messagesOf(result.graph);
                this.selected = null;
                this.dirty = false;
                this.unpublished = result.unpublished;
                this.status = 'Versão copiada para o rascunho. Publique para valer.';
                await this.recheck();
            },
        };
    });
});
