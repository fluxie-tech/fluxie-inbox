<div
    class="flex min-h-0 flex-1 flex-col"
    {{-- O x-data carrega o grafo da carga da página; sem isto o Livewire reescreve o atributo a cada gravação e o Alpine recria o editor (perde a seleção). --}}
    wire:ignore.self
    x-data="flowEditor($wire)"
    data-config="{{ json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}"
    x-on:keydown.window="shortcut($event)"
>
    {{-- O módulo do editor vai para o <head>: na carga completa executa antes de o Alpine iniciar (`alpine:init`) e, no wire:navigate, o Livewire espera os scripts novos do <head> antes de trocar o <body>, então `flowEditor` já existe quando o x-data nasce. --}}
    @push('head')
        @vite('resources/js/flow-editor.js')
    @endpush

    <x-desktop-only />

    <header data-editor-header class="max-lg:hidden flex flex-wrap items-center gap-3 border-b border-line bg-surface px-6 py-4">
        <div class="min-w-40 flex-1">
            <a href="{{ route('automacao') }}" wire:navigate class="inline-flex min-h-8 items-center text-xs text-ink-3 hover:text-ink hover:underline">← Automação</a>
            <div class="flex min-w-0 items-center gap-2">
                <h1 class="truncate text-xl font-medium text-ink">{{ $workflow->name }}</h1>
                {{-- O estado é o da lista (Rascunho, Publicado, Ativo); publicar pela primeira vez o troca sem recarregar. --}}
                <x-status-badge tone="neutral" x-show="state === 'Rascunho'" x-cloak>Rascunho</x-status-badge>
                <x-status-badge tone="accent" x-show="state === 'Publicado'" x-cloak>Publicado</x-status-badge>
                <x-status-badge tone="ok" x-show="state === 'Ativo'" x-cloak>Ativo</x-status-badge>
                {{-- Salvar grava só o rascunho: a versão no ar continua a anterior até publicar. --}}
                <x-status-badge tone="warn" x-show="unpublished && state !== 'Rascunho'" x-cloak>Alterações não publicadas</x-status-badge>
            </div>
        </div>

        <p class="text-xs text-ink-3" role="status" x-text="busy ? 'Salvando…' : (dirty ? 'Alterações não salvas' : status)"></p>

        <flux:button size="sm" variant="outline" x-on:click="panel === 'test' ? closeTest() : openTest()" x-bind:disabled="busy || failed" x-bind:aria-pressed="panel === 'test'">Testar</flux:button>
        <flux:button size="sm" variant="outline" x-on:click="save()" x-bind:disabled="busy || failed">Salvar</flux:button>
        <flux:button size="sm" variant="primary" x-on:click="publish()" x-bind:disabled="busy || failed">Publicar</flux:button>
    </header>

    <p x-show="failed" x-cloak class="border-b border-danger/30 bg-danger/10 px-4 py-2 text-sm text-danger" role="alert">
        Não foi possível carregar o editor visual. Recarregue a página; se continuar, avise o suporte.
    </p>

    @error('graph')
        <p class="border-b border-danger/30 bg-danger/10 px-4 py-2 text-sm text-danger max-lg:hidden" role="alert">{{ $message }}</p>
    @enderror

    {{-- Altura mínima: com as faixas de aviso, o canvas não some (a página rola em tela baixa). --}}
    <div class="flex min-h-64 flex-1 max-lg:hidden">
        <aside class="w-36 shrink-0 space-y-1 overflow-y-auto border-e border-line bg-surface p-3" aria-label="Blocos">
            <p class="text-xs font-semibold text-ink-3">Adicionar bloco</p>
            <template x-for="(block, index) in palette" x-bind:key="block.key">
                <div>
                    <p x-show="index === 0 || palette[index - 1].group !== block.group" class="mt-2 text-xs text-ink-3" x-text="block.group"></p>
                    <button type="button" class="min-h-8 w-full rounded-md border border-line bg-surface px-2 py-1 text-start text-xs font-medium text-ink shadow-xs hover:bg-muted" x-on:click="add(block)" x-text="block.label"></button>
                </div>
            </template>
        </aside>

        {{-- O canvas é do Rete: o Livewire não pode reescrever o que está aqui dentro. --}}
        {{-- Aviso ao leitor de tela: o role="status" fica sempre na página, fora do elemento `aria-busy`, e só ganha o texto enquanto o canvas monta. --}}
        <p role="status" class="sr-only" x-text="loading ? 'Carregando o editor…' : ''"></p>
        <div class="relative min-w-0 flex-1" x-bind:aria-busy="loading">
            <p id="flow-keys-help" class="sr-only">Enter abre as propriedades do bloco, Delete o apaga e as setas o movem (com Shift, mais longe).</p>
            <div wire:ignore class="flow-canvas absolute inset-0 overflow-hidden bg-canvas" x-ref="canvas" tabindex="-1" aria-label="Canvas da automação"></div>
            <x-flow-canvas-skeleton />

            <div class="absolute start-3 top-3 z-10 flex flex-wrap gap-1" role="toolbar" aria-label="Controles do canvas">
                <flux:button size="xs" x-on:click="undo()" x-bind:disabled="failed || !canUndo">Desfazer</flux:button>
                <flux:button size="xs" x-on:click="redo()" x-bind:disabled="failed || !canRedo">Refazer</flux:button>
                <flux:button size="xs" icon="minus" x-on:click="zoom(1 / 1.25)" x-bind:disabled="failed" aria-label="Afastar" title="Afastar" />
                <flux:button size="xs" icon="plus" x-on:click="zoom(1.25)" x-bind:disabled="failed" aria-label="Aproximar" title="Aproximar" />
                <flux:button size="xs" x-on:click="fit()" x-bind:disabled="failed">Centralizar</flux:button>
                <flux:button size="xs" x-on:click="organize()" x-bind:disabled="failed">Organizar blocos</flux:button>
            </div>

            {{-- Menu do clique direito: no fundo adiciona bloco; num bloco duplica ou apaga (o Início não). --}}
            <div x-show="menu" x-cloak x-on:click.outside="menu = null" x-on:keydown.escape.window="menu = null" x-ref="menu" role="menu" aria-label="Ações do canvas"
                 class="fixed z-50 flex max-h-[calc(100dvh-1rem)] w-52 flex-col gap-0.5 overflow-y-auto rounded-lg border border-line bg-surface p-1 shadow-lg"
                 x-bind:style="menuStyle">
                <template x-if="menu && menu.nodeId">
                    <div class="flex flex-col gap-0.5">
                        <template x-if="menu.type === 'inicio'"><p class="px-2 py-1 text-xs text-ink-3">O Início não se duplica nem se apaga.</p></template>
                        <template x-if="menu.type !== 'inicio'">
                            <div class="flex flex-col gap-0.5">
                                <flux:button size="sm" variant="ghost" class="w-full justify-start" x-on:click="menuDuplicate()">Duplicar</flux:button>
                                <flux:button size="sm" variant="ghost" class="w-full justify-start" x-on:click="menuRemove()">Apagar</flux:button>
                            </div>
                        </template>
                    </div>
                </template>
                <template x-if="menu && !menu.nodeId">
                    <div class="flex flex-col gap-0.5">
                        <p class="px-2 py-1 text-xs font-semibold text-ink-3">Adicionar bloco</p>
                        <template x-for="block in palette" x-bind:key="block.key">
                            <flux:button size="sm" variant="ghost" class="w-full justify-start" x-on:click="menuAdd(block)" x-text="block.label"></flux:button>
                        </template>
                    </div>
                </template>
            </div>
        </div>

        {{-- A conversa de teste ocupa o lugar das propriedades: nada cobre o canvas, nem em janela estreita. O estado vem de `$wire.sim`. --}}
        <aside x-show="panel === 'test'" x-cloak class="flex w-90 shrink-0 flex-col gap-3 overflow-y-auto border-s border-line bg-surface p-4" aria-label="Testar o fluxo">
            <div class="flex items-center gap-2">
                <h2 class="flex-1 text-sm font-semibold text-ink">Testar o fluxo</h2>
                <flux:button size="xs" variant="subtle" x-on:click="closeTest()">Fechar</flux:button>
            </div>
            <p class="text-xs text-ink-3">Conversa de teste sobre o rascunho atual, mesmo sem salvar. Nada é enviado nem gravado.</p>

            <label class="block text-xs text-ink-2">
                <span>Agora</span>
                <select class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-ink" x-model="clock" x-on:change="testStart()" x-bind:disabled="busy">
                    <option value="real">Agora: horário real</option>
                    <option value="aberto">Dentro do expediente</option>
                    <option value="fechado">Fora do expediente</option>
                </select>
            </label>

            <div class="flex gap-2">
                <flux:button size="xs" x-on:click="testStart()" x-bind:disabled="busy">Reiniciar</flux:button>
                <flux:button size="xs" x-on:click="testSilence()" x-bind:disabled="busy || !testWaiting()">Simular silêncio</flux:button>
            </div>

            <div x-show="hasSimErrors" class="rounded-lg border border-warn-line bg-warn-soft p-2 text-xs text-warn" role="alert">
                <p class="font-semibold">Corrija o fluxo antes de testar:</p>
                <ul role="list" class="mt-1 space-y-0.5">
                    <template x-for="error in $wire.simErrors" x-bind:key="error">
                        <li class="flex items-start gap-2"><span aria-hidden="true" class="flex min-h-6 pointer-coarse:min-h-11 items-center">•</span><button type="button" class="min-h-6 pointer-coarse:min-h-11 text-start underline" x-on:click="focus(error)" x-text="errorLabel(error)"></button></li>
                    </template>
                </ul>
            </div>

            <div class="space-y-2" role="log" aria-live="polite" aria-label="Conversa de teste">
                <template x-for="(line, index) in simLog" x-bind:key="index">
                    <p
                        class="whitespace-pre-wrap text-sm"
                        x-bind:class="{
                            'mr-6 rounded-lg border border-line bg-canvas p-2 text-ink': line.kind === 'bot',
                            'ml-6 rounded-lg bg-accent/20 p-2 text-ink': line.kind === 'cliente',
                            'rounded border border-dashed border-line px-2 py-1 text-xs italic text-ink-3': line.kind === 'efeito',
                            'text-center text-xs text-ink-3': line.kind === 'sistema',
                        }"
                        x-text="line.text"
                    ></p>
                </template>
            </div>

            <p x-show="simOutcome" class="rounded-lg border border-line bg-canvas p-2 text-xs font-semibold text-ink" x-text="simOutcomeText"></p>

            {{-- O -bottom-4 e o pb-4 cobrem o p-4 do painel: sem isso a conversa aparece por baixo do formulário preso. --}}
            <form x-show="simSession" class="sticky -bottom-4 space-y-1 border-t border-line bg-surface pt-2 pb-4" x-on:submit.prevent="testReply()">
                <label class="block text-xs text-ink-2" for="sim-text">Resposta do cliente</label>
                <div class="flex gap-2">
                    <input id="sim-text" type="text" maxlength="1000" autocomplete="off" wire:model="simText" x-bind:disabled="busy || simOutcome" class="min-w-0 flex-1 rounded-lg border border-line bg-surface p-2 text-sm text-ink">
                    <flux:button size="sm" type="submit" :loading="false" x-bind:disabled="busy || simOutcome">Enviar</flux:button>
                </div>
                @error('simText')
                    <p class="text-xs text-danger" role="alert">{{ $message }}</p>
                @enderror
            </form>

            <div x-show="simTrail.length > 0">
                <p class="text-xs font-semibold uppercase tracking-wide text-ink-3">Blocos percorridos</p>
                <ol class="mt-1 list-decimal space-y-0.5 ps-5 text-xs text-ink-2">
                    <template x-for="(id, index) in simTrail" x-bind:key="index + id">
                        <li x-bind:class="id === testCurrent() && 'font-semibold text-ink'" x-text="testLabel(id)"></li>
                    </template>
                </ol>
            </div>

            <div x-show="testVars().length > 0">
                <p class="text-xs font-semibold uppercase tracking-wide text-ink-3">Variáveis</p>
                <dl class="mt-1 space-y-0.5 text-xs">
                    <template x-for="item in testVars()" x-bind:key="item.key">
                        <div class="flex gap-2"><dt class="font-mono text-ink-3" x-text="item.key"></dt><dd class="min-w-0 break-words text-ink" x-text="item.value"></dd></div>
                    </template>
                </dl>
            </div>
        </aside>

        <aside x-show="panel === 'props'" data-flow-props class="w-90 shrink-0 space-y-4 overflow-y-auto border-s border-line bg-surface p-4" aria-label="Propriedades do bloco">
            {{-- Os problemas ficam no topo do painel, onde se corrige: clicar num leva ao bloco. --}}
            <div x-show="errors.length > 0" x-cloak class="rounded-lg border border-warn-line bg-warn-soft p-3 text-sm text-warn" role="alert">
                <p class="font-semibold">Corrija antes de publicar:</p>
                <ul role="list" class="mt-1 space-y-0.5">
                    <template x-for="error in errors" x-bind:key="error">
                        <li class="flex items-start gap-2"><span aria-hidden="true" class="flex min-h-6 pointer-coarse:min-h-11 items-center">•</span><button type="button" class="min-h-6 pointer-coarse:min-h-11 text-start underline" x-on:click="focus(error)" x-text="errorLabel(error)"></button></li>
                    </template>
                </ul>
            </div>

            <template x-if="selected">
                <div class="space-y-3">
                    <p class="text-sm font-semibold text-ink" x-text="blockLabel(selected.type)"></p>

                    <template x-for="field in fields()" x-bind:key="selected.id + field.key">
                        <div data-variable-field>
                            <label class="block text-xs text-ink-2" x-bind:class="{ 'flex! items-start gap-2': field.kind === 'flag' }">
                                <span x-bind:class="{ 'order-2 pt-1': field.kind === 'flag' }" x-text="field.label"></span>

                                <template x-if="field.kind === 'textarea'">
                                    <textarea rows="4" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-ink" x-model="selected.data[field.key]" x-on:input="apply()"></textarea>
                                </template>
                                <template x-if="field.kind === 'text'">
                                    <input type="text" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-ink" x-model="selected.data[field.key]" x-on:input="apply()">
                                </template>
                                <template x-if="field.kind === 'number'">
                                    <input type="number" x-bind:min="field.min" x-bind:max="field.max" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-ink" x-model.number="selected.data[field.key]" x-on:input="apply()">
                                </template>
                                <template x-if="field.kind === 'lines'">
                                    <textarea rows="5" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-ink" x-bind:value="linesValue(field.key)" x-on:change="setLines(field.key, $event.target.value)"></textarea>
                                </template>
                                <template x-if="field.kind === 'select'">
                                    <select class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-ink" x-model="selected.data[field.key]" x-on:change="apply()">
                                        <template x-for="option in field.options" x-bind:key="option[0]">
                                            <option x-bind:value="option[0]" x-text="option[1]"></option>
                                        </template>
                                    </select>
                                </template>
                                <template x-if="field.kind === 'sector'">
                                    <select class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-ink" x-model.number="selected.data[field.key]" x-on:change="apply()">
                                        <option value="">Setor escolhido no menu</option>
                                        <template x-for="sector in sectors" x-bind:key="sector.id">
                                            <option x-bind:value="sector.id" x-text="sector.name"></option>
                                        </template>
                                    </select>
                                </template>
                                <template x-if="field.kind === 'flag'">
                                    <span class="order-1 inline-flex min-h-6 min-w-6 shrink-0 items-center justify-center"><input type="checkbox" class="block size-4" x-model="selected.data[field.key]" x-on:change="applyLater()"></span>
                                </template>
                                <template x-if="field.kind === 'user'">
                                    <select class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-ink" x-model.number="selected.data[field.key]" x-on:change="apply()">
                                        <option value="">Ninguém (só a fila)</option>
                                        <template x-for="user in users" x-bind:key="user.id">
                                            <option x-bind:value="user.id" x-text="user.name"></option>
                                        </template>
                                    </select>
                                </template>
                                <template x-if="field.kind === 'tag'">
                                    <select class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-ink" x-model.number="selected.data[field.key]" x-on:change="apply()">
                                        <option value="">Escolha a etiqueta</option>
                                        <template x-for="tag in tags" x-bind:key="tag.id">
                                            <option x-bind:value="tag.id" x-text="tag.label"></option>
                                        </template>
                                    </select>
                                </template>
                            </label>
                            <template x-if="field.kind === 'textarea'">
                                <select aria-label="Inserir variável" class="mt-1 w-full rounded-lg border border-line bg-surface p-1.5 text-xs text-ink-2" x-on:focus="refreshVariables" x-on:mousedown="refreshVariables" x-on:change="insertVariable($event, field.key)">
                                        <option value="">Inserir variável…</option>
                                        <template x-for="variable in variableList" x-bind:key="variable.key">
                                            <option x-bind:value="variable.key" x-text="variable.text"></option>
                                        </template>
                                    </select>
                            </template>
                        </div>
                    </template>

                    {{-- Ligar pelo teclado: uma lista por saída do bloco, sem precisar arrastar a bolinha. --}}
                    <div x-show="links.length > 0" class="space-y-3" data-flow-links>
                        <template x-for="link in links" x-bind:key="link.port">
                            <label class="block text-xs text-ink-2">
                                <span x-text="link.title"></span>
                                <select class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-ink" x-on:change="connect(link.port, $event.target.value)">
                                    <option value="" x-bind:selected="link.target === ''">Sem ligação</option>
                                    <template x-for="choice in choices" x-bind:key="choice.id">
                                        <option x-bind:value="choice.id" x-bind:selected="choice.id === link.target" x-text="choice.name"></option>
                                    </template>
                                </select>
                            </label>
                        </template>
                    </div>

                    <p x-show="selected.type === 'mensagem' || selected.type === 'pergunta' || selected.type === 'menu' || selected.type === 'menu_setores'" class="text-xs text-ink-3">
                        Variáveis: &#123;&#123;nome&#125;&#125;, &#123;&#123;empresa&#125;&#125;, &#123;&#123;protocolo&#125;&#125;, &#123;&#123;setor&#125;&#125;, &#123;&#123;horario&#125;&#125;, &#123;&#123;proximo_horario&#125;&#125;, &#123;&#123;espera&#125;&#125; e as das perguntas.
                    </p>

                    <flux:button size="sm" variant="subtle" icon="trash" x-show="selected.type !== 'inicio'" x-on:click="remove()" class="hover:text-danger! focus-visible:text-danger!">Remover bloco</flux:button>
                </div>
            </template>
            <div x-show="! selected" class="space-y-3">
                <p class="text-xs text-ink-3">Clique em um bloco para editar (ou use Tab até ele e Enter). Arraste da bolinha de saída até a entrada de outro bloco para ligar.</p>

                <hr class="border-line">

                <div class="space-y-3">
                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-3">Mensagens da Automação</p>
                    <p class="text-xs text-ink-3">O que a Automação diz sozinha. Em branco vale o texto padrão (mostrado cinza). O aviso de um bloco, quando preenchido, vale mais que estes.</p>

                    <template x-for="item in catalog" x-bind:key="item.key">
                        <div class="text-xs text-ink-2">
                            <label>
                                <span x-text="item.label"></span>
                                <textarea rows="3" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-ink" x-bind:placeholder="item.default" x-bind:disabled="item.key === 'rodape_sair' && exitHintHidden()" x-bind:value="messageText(item.key)" x-on:input="setMessage(item.key, $event.target.value)"></textarea>
                            </label>
                            <template x-if="item.key === 'rodape_sair'">
                                <label class="mt-1 flex min-h-6 items-center gap-2">
                                    <input type="checkbox" x-bind:checked="exitHintHidden()" x-on:change="toggleExitHint($event.target.checked)">
                                    <span>Não mostrar a dica (o #sair continua valendo)</span>
                                </label>
                            </template>
                            <flux:button type="button" size="xs" variant="subtle" class="mt-1" x-show="canResetMessage(item.key)" x-on:click="resetMessage(item.key)">Usar o padrão</flux:button>
                        </div>
                    </template>

                    <p class="text-xs text-ink-3">
                        Variáveis: &#123;&#123;nome&#125;&#125;, &#123;&#123;empresa&#125;&#125;, &#123;&#123;protocolo&#125;&#125;, &#123;&#123;setor&#125;&#125; (só nos avisos de encaminhamento), &#123;&#123;horario&#125;&#125;, &#123;&#123;proximo_horario&#125;&#125; e &#123;&#123;espera&#125;&#125;.
                    </p>
                </div>
            </div>

            <hr class="border-line">

            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-ink-3">Versões publicadas</p>
                <ul class="mt-2 space-y-2">
                    <template x-for="version in versions" x-bind:key="version.id">
                        <li class="text-xs">
                            <p class="font-semibold text-ink" x-text="'Versão ' + version.number"></p>
                            <p class="text-ink-3" x-text="version.at + ' · ' + version.by"></p>
                            <flux:button type="button" size="xs" variant="subtle" class="mt-1" x-on:click="restoreVersion(version.id)">Restaurar no rascunho</flux:button>
                        </li>
                    </template>
                </ul>
                <p x-show="versions.length === 0" class="mt-2 text-xs text-ink-3">Ainda não publicado.</p>
            </div>
        </aside>
    </div>

    {{-- Saída com mudança não salva (link, Ctrl+K, Voltar): resources/js/flow-editor/leave-guard.js abre este diálogo. Esc vale "Continuar editando"; o clique fora não fecha. O `inboxModal` dá ao diálogo o nome do h2 (o `aria-labelledby` no flux:modal iria para o ui-modal, não para o dialog). --}}
    <flux:modal name="leave-editor" :closable="false" :dismissible="false" x-on:close="keepEditing()" class="w-[calc(100vw-2rem)] max-w-[440px]">
        <div x-data="inboxModal" class="space-y-4">
            <div class="space-y-1">
                <h2 id="leave-editor-title" class="text-base font-semibold text-ink">Sair sem salvar?</h2>
                <p class="text-sm text-ink-3">As alterações deste rascunho ainda não foram salvas e se perdem se você sair agora.</p>
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:button size="sm" variant="subtle" x-on:click="leaveWithoutSaving()">Sair sem salvar</flux:button>
                <flux:button size="sm" variant="outline" autofocus x-on:click="keepEditing()">Continuar editando</flux:button>
                <flux:button size="sm" variant="primary" x-on:click="saveAndLeave()" x-bind:disabled="busy">Salvar e sair</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Quem usa leitor de tela ouve aqui o que o teclado fez (mover, ligar). --}}
    <p class="sr-only" role="status" x-text="announcement"></p>
</div>
