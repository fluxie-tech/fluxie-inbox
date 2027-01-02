{{-- Rodapé da conversa: barra de quem pega a conversa, campo de resposta, nota privada, anexos e voz. Recebe do componente `$ticket`, `$canReply`, `$canClaim`, `$canTakeover`, `$replyTo` e `$attachments` (propriedade pública); `$canCompose` e `$noteOnly` são calculados aqui. --}}
{{-- Modo Responder/Nota privada e rascunhos por modo: ver resources/js/composer-mode.js. Quem só pode assumir também tem o campo: o envio assume (ver ReplyClaim). Conversa de outra pessoa: a barra tem o "Assumir de <nome>" e o campo fica só para nota privada (quem pode tomar a conversa). --}}
@php
    $noteOnly = ! $canReply && ! ($canClaim && $ticket->channel->active) && $canTakeover;
    $canCompose = $canReply || ($canClaim && $ticket->channel->active) || $noteOnly;
    $claimOnSend = $canCompose && ! $canReply && ! $noteOnly;
    // Em triagem da Automação não há campo: a faixa da conversa já diz o que fazer, e o rodapé fica de fora.
    $inTriage = ! $canCompose && $ticket->status === \App\Enums\TicketStatus::PENDENTE;
    // Encerrado: a faixa "Encerrada · motivo" da conversa já diz que é só leitura; o rodapé não repete.
    $footerHidden = $inTriage || $ticket->status === \App\Enums\TicketStatus::ENCERRADO;
    $ownerName = $ticket->assignee === null ? null : \Illuminate\Support\Str::before(trim($ticket->assignee->name), ' ');
@endphp
<footer
    {{-- Escondido na triagem e no ticket encerrado: o toast não sobe por um rodapé que não aparece. --}}
    @if (! $footerHidden) data-conversation-footer @endif
    wire:key="footer-{{ $ticket->id }}-{{ $noteOnly ? 'note' : ($canCompose ? 'reply' : 'read') }}"
    @if ($canCompose)
        data-limit="{{ \App\Actions\Inbox\SendComposedMessage::MESSAGE_LIMIT }}"
        x-data="composerMode($wire, {{ $ticket->id }}, {{ auth()->id() }}, {{ $noteOnly ? 'true' : 'false' }})"
        x-on:note-from-message.window="addToNote($event.detail)"
        x-on:emoji-insert="insert($event.detail)"
        x-on:composer-focus.window="focusField()"
        x-on:attachments-changed="attachmentsChanged()"
        x-bind:class="mode === 'note' ? 'border-warn-line bg-warn-soft' : 'border-line bg-surface'"
    @endif
    class="border-t p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] {{ $canCompose ? '' : 'border-line bg-surface' }}{{ $footerHidden ? ' hidden' : '' }}"
>
    @if ($ticket->status !== \App\Enums\TicketStatus::ENCERRADO)
        {{-- "Maria está digitando…" de um colega da conversa (nota interna não gera aviso). --}}
        <div data-presence-typing="{{ $ticket->id }}" role="status" aria-live="polite"><p x-cloak x-show="$store.ticketPresence.typingText({{ $ticket->id }})" class="mb-1.5 text-xs font-medium text-ink-2" x-text="$store.ticketPresence.typingText({{ $ticket->id }})"></p></div>
    @endif
    <div data-testid="composer-column" class="w-full">
        @if ($replyTo)
            <div @if ($canCompose) x-show="mode === 'reply'" @endif class="mb-2 flex items-start gap-2 rounded-md border-l-4 border-accent bg-canvas px-3 py-2 text-xs" role="status">
                <div class="min-w-0 flex-1">
                    @include('livewire.inbox.quote-preview', ['quote' => $replyTo, 'heading' => 'Respondendo a '.$replyTo['author']])
                </div>
                <flux:button type="button" size="xs" variant="ghost" icon="x-mark" wire:click="cancelReply" aria-label="Cancelar resposta" />
            </div>
        @endif

        @if ($canCompose)
            @if ($claimOnSend)
                {{-- Sem dono: com colega confirmado na conversa fica o Assumir (presença ainda desconhecida conta como sem colega); sem colega, o campo e o envio assume. --}}
                <div data-claim-prompt x-cloak x-show="$store.ticketPresence.colleagueViewing({{ $ticket->id }}) && !(filled || $wire.attachments.length > 0)" class="flex flex-wrap items-center justify-between gap-2 pointer-coarse:flex-nowrap">
                    <p class="min-w-0 truncate text-sm text-ink-2">Sem responsável<span class="ms-1 empty:hidden before:me-1 before:content-['·']" x-text="$store.ticketPresence.colleagueLabel({{ $ticket->id }})"></span></p>
                    <flux:button variant="primary" size="sm" icon="check" class="shrink-0" data-shortcut="a" :tooltip="$shortcuts ? 'Assumir' : null" :tooltip:kbd="$shortcuts ? 'A' : null" :aria-keyshortcuts="$shortcuts ? 'A' : null" wire:click="claim" wire:target="claim" wire:loading.attr="disabled">Assumir</flux:button>
                </div>
                {{-- Colega chegou com texto ou anexo já no campo: o campo fica (perder o foco no meio da digitação é pior); só o aviso aparece. --}}
                <p data-claim-colleague x-cloak x-show="$store.ticketPresence.colleagueLabel({{ $ticket->id }}) && (filled || $wire.attachments.length > 0)" class="mb-1.5 text-xs text-ink-3" role="status" x-text="$store.ticketPresence.colleagueLabel({{ $ticket->id }})"></p>
            @elseif ($noteOnly)
                {{-- Conversa de outra pessoa: o único lugar de tomá-la. A confirmação evita escrever ao cliente por cima de quem atende. --}}
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2 pointer-coarse:flex-nowrap">
                    <p class="min-w-0 truncate text-sm text-ink-2">Conversa de {{ $ownerName }}</p>
                    <flux:button variant="primary" size="sm" icon="arrow-uturn-left" class="shrink-0" data-shortcut="a" :tooltip="$shortcuts ? 'Assumir' : null" :tooltip:kbd="$shortcuts ? 'A' : null" :aria-keyshortcuts="$shortcuts ? 'A' : null" wire:click="takeover({{ $ticket->assigned_user_id }})" data-confirm="Assumir esta conversa de {{ $ticket->assignee?->name }}?" data-confirm-label="Assumir" data-confirm-tone="primary">Assumir de {{ $ownerName }}</flux:button>
                </div>
            @endif

            <div
                wire:key="composer-{{ $ticket->id }}-{{ $canReply ? 'reply' : ($noteOnly ? 'note' : 'claim') }}"
                @if ($claimOnSend) data-claim-composer @endif
                x-data="attachTray($wire, {{ $ticket->id }})"
                x-on:dragover.prevent="dragging = true"
                x-on:dragleave.prevent="dragging = false"
                x-on:drop.prevent="drop($event)"
                x-on:paste="paste($event)"
                x-on:offline.window="dropUploads()"
                x-on:voice-phase.window="voiceBusy = $event.detail !== 'idle'"
                x-bind:class="dragging ? 'rounded-md ring-2 ring-accent' : ''"
            >
                @if ($attachments !== [])
                    {{-- O servidor insere a bandeja já pronta: `revealOnInsert` abre o `x-collapse` logo depois de inserida (attach-tray.js). --}}
                    <div x-data="revealOnInsert" x-show="shown" x-cloak x-collapse.duration.200ms>
                        <ul x-show="!voiceBusy" class="mb-2 flex flex-wrap gap-2" aria-label="Arquivos para enviar">
                            @foreach ($attachments as $index => $file)
                                <li wire:key="attachment-{{ $index }}-{{ $file->getFilename() }}" class="flex items-center gap-2 rounded-md border border-line bg-canvas px-2 py-1 text-xs">
                                    <flux:icon.paper-clip class="size-3.5 text-ink-3" />
                                    <span class="max-w-40 truncate text-ink">{{ $file->getClientOriginalName() }}</span>
                                    <span class="tabular-nums text-ink-3">{{ \Illuminate\Support\Number::fileSize($file->getSize(), 1) }}</span>
                                    <flux:button type="button" size="xs" variant="ghost" icon="x-mark" wire:click="removeAttachment({{ $index }})" aria-label="Remover {{ $file->getClientOriginalName() }}" />
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <p x-show="uploading > 0" x-cloak class="mb-2 text-xs text-ink-3" role="status">Enviando arquivo…</p>
                <p x-show="notice" x-cloak x-text="notice" class="mb-2 text-xs text-danger" role="alert"></p>
                @error('attachments')
                    <p class="mb-2 text-xs text-danger" role="alert">{{ $message }}</p>
                @enderror

                {{-- Gravador de voz: o estado vive no Alpine (wire:ignore); ver resources/js/voice-recorder.js --}}
                <div wire:ignore x-data="voiceRecorder($wire, {{ $ticket->id }})" x-on:voice-start.window="start()" x-on:offline.window="dropUploads()">
                    <p x-show="error" x-cloak x-text="error" class="mb-2 text-xs text-danger" role="alert"></p>

                    <div x-show="phase === 'recording'" x-cloak x-collapse.duration.200ms>
                        <div class="mb-2 flex items-center gap-3 rounded-md border border-danger/40 bg-danger/10 px-3 py-2">
                            <span class="size-2 animate-pulse rounded-full bg-danger" aria-hidden="true"></span>
                            <span class="tabular-nums text-sm text-ink" x-text="clock" role="timer"></span>
                            <span class="flex-1 text-xs text-ink-2">Gravando… o cliente vê "gravando áudio"</span>
                            <flux:button type="button" size="xs" variant="subtle" x-on:click="discard()">Descartar</flux:button>
                            <flux:button type="button" size="xs" variant="primary" x-on:click="stop()">Parar</flux:button>
                        </div>
                    </div>

                    <div x-show="phase === 'preview'" x-cloak x-collapse.duration.200ms>
                        <div class="mb-2 flex items-center gap-2 rounded-md border border-line bg-canvas px-3 py-2">
                            <audio x-bind:src="url" controls class="h-9 min-w-0 flex-1"></audio>
                            <flux:button type="button" size="xs" variant="subtle" x-on:click="rerecord()" x-bind:disabled="sending">Regravar</flux:button>
                            <flux:button type="button" size="xs" variant="subtle" x-on:click="discard()" x-bind:disabled="sending">Descartar</flux:button>
                            <flux:button type="button" size="xs" variant="primary" x-on:click="send()" x-bind:disabled="sending">Enviar</flux:button>
                        </div>
                    </div>
                </div>

                @error('voice')
                    <p class="mb-2 text-xs text-danger" role="alert">{{ $message }}</p>
                @enderror

                <form data-testid="composer-form" method="dialog" x-on:submit.prevent="uploading === 0 && submit()" x-on:input="onInput($event)" x-on:click="caretMoved($event)" x-on:keyup="caretMoved($event)" x-on:focusout="closeLists()" class="flex flex-col gap-2" x-show="!voiceBusy">
                    <input
                        type="file"
                        multiple
                        class="hidden"
                        x-ref="picker"
                        aria-label="Escolher arquivos"
                        accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.csv,.mp3,.ogg,.m4a,.mp4"
                        x-on:change="pickFiles($event)"
                    >
                    {{-- Linha 1: abas Responder/Nota. Linha 2: ferramentas, campo e mic (vira Enviar com texto ou arquivo).
                         No toque a linha 1 só aparece em nota (a dica e o "Sair da nota"): a troca de modo fica no menu "+", e o campo ganha a altura. --}}
                    <div data-testid="composer-modes" class="flex items-center gap-3" x-bind:class="mode === 'reply' ? 'pointer-coarse:hidden' : ''">
                        {{-- Mesmo desenho do controle segmentado do Flux (abas da fila): trilho h-8, opção escolhida em superfície; o modo Nota fica âmbar. --}}
                        <div class="inline-flex h-8 rounded-lg bg-muted p-[3px] pointer-coarse:hidden" role="tablist" aria-label="Tipo de envio" x-on:keydown="tabKeys($event)">
                            <button type="button" role="tab" data-testid="mode-reply" @if ($noteOnly) hidden @endif x-bind:tabindex="mode === 'reply' ? 0 : -1" x-on:click="toggle('reply')" x-bind:aria-selected="mode === 'reply'" x-bind:class="mode === 'reply' ? 'bg-surface text-ink shadow-xs ring-1 ring-line' : 'text-ink-2 hover:text-ink'" class="flex items-center rounded-md px-3 text-sm font-medium whitespace-nowrap">Mensagem</button>
                            <button type="button" role="tab" data-testid="mode-note" x-bind:tabindex="mode === 'note' ? 0 : -1" x-on:click="toggle('note')" x-bind:aria-selected="mode === 'note'" x-bind:class="mode === 'note' ? 'bg-warn-soft text-warn shadow-xs ring-1 ring-warn-line' : 'text-ink-2 hover:text-ink'" class="flex items-center gap-1.5 rounded-md px-3 text-sm font-medium whitespace-nowrap"><flux:icon.lock-closed variant="micro" class="size-3.5" />Nota privada</button>
                        </div>
                        {{-- Dica do modo, à direita do segmentado; em nota fica em warn. --}}
                        <p class="ms-auto min-w-0 truncate text-xs text-ink-3 pointer-coarse:hidden" x-show="mode === 'reply'" x-cloak>Enter envia · Shift+Enter quebra a linha</p>
                        <p class="ms-auto min-w-0 truncate pointer-coarse:ms-0 pointer-coarse:flex-1 pointer-coarse:whitespace-normal text-xs font-semibold text-warn" x-show="mode === 'note'" x-cloak role="status">Só a equipe vê · @ avisa um colega</p>
                        @unless ($noteOnly)
                            <flux:button type="button" size="sm" variant="subtle" icon="x-mark" class="shrink-0 pointer-fine:hidden" x-show="mode === 'note'" x-cloak x-on:click="toggle('reply')">Sair da nota</flux:button>
                        @endunless
                    </div>
                    {{-- Coluna larga (@md): uma linha só. Coluna estreita (1280 px com o painel de contato aberto): o campo ocupa a linha de cima e as ferramentas ficam embaixo. --}}
                    {{-- Sem responsável e com colega na conversa, o Assumir da barra libera o campo de Responder; a Nota privada fica sempre à mão, sem assumir. --}}
                    <div data-testid="composer-tools" @if ($claimOnSend) x-cloak x-show="mode === 'note' || filled || $wire.attachments.length > 0 || !$store.ticketPresence.colleagueViewing({{ $ticket->id }})" @endif class="flex flex-wrap items-end gap-2 pointer-coarse:flex-nowrap pointer-coarse:gap-1.5">
                    {{-- Seletor de emoji: o elemento vive no Alpine (wire:ignore); ver resources/js/emoji-picker.js --}}
                    <div class="relative pointer-coarse:hidden" wire:ignore x-data="emojiPicker" x-on:keydown.escape.window.capture="close(true, $event)" x-on:click.outside="close()">
                        <flux:button type="button" variant="subtle" icon="face-smile" aria-label="Emoji" title="Emoji" aria-haspopup="dialog" x-bind:aria-expanded="open.toString()" x-on:click="toggle()" />
                        <div x-ref="panel" x-show="open" x-cloak x-transition:enter="transition duration-(--duration-fast) ease-(--ease-out)" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition duration-(--duration-fast) ease-(--ease-out) pointer-events-none" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" role="dialog" aria-label="Seletor de emoji" class="origin-bottom-left absolute bottom-full start-0 z-20 mb-2 overflow-hidden rounded-lg border border-line shadow-lg"></div>
                    </div>
                    <flux:button type="button" variant="subtle" icon="paper-clip" class="pointer-coarse:hidden" aria-label="Anexar arquivo" title="Anexar arquivo" x-show="mode === 'reply'" x-on:click="$refs.picker.click()" />

                    {{-- Só em nota: põe um "@" no cursor e abre a lista de colegas (a mesma do "@" digitado). O mousedown não tira o foco do campo, senão o focusout do form fecharia a lista antes do clique. --}}
                    <flux:button type="button" variant="subtle" size="sm" icon="at-symbol" class="pointer-coarse:hidden" aria-label="Mencionar colega" title="Mencionar colega" aria-haspopup="listbox" x-cloak x-show="mode === 'note'" x-bind:aria-expanded="mentionOpen.toString()" x-on:mousedown.prevent x-on:click="mention()" />

                    <div class="relative" x-on:keydown.escape.window.capture="closeQuickReplies($event)" x-on:click.outside="closeQuickMenu()">
                        {{-- No toque e em coluna muito estreita, um "+" só junta anexo, respostas rápidas, a troca de modo e a menção: o campo fica com a largura. A lista de respostas vem do servidor uma vez; ver resources/js/composer-mode.js. --}}
                        <flux:button type="button" variant="subtle" icon="bolt" class="@max-sm:hidden pointer-coarse:hidden" aria-label="Respostas rápidas" title="Respostas rápidas" aria-haspopup="true" x-bind:aria-expanded="quickMenuOpen.toString()" x-on:click="toggleQuickMenu()" />
                        <flux:button type="button" variant="subtle" icon="plus" class="@sm:pointer-fine:hidden" aria-label="Mais ações" title="Mais ações" aria-haspopup="menu" x-bind:aria-expanded="moreOpen.toString()" x-on:click="toggleMore()" />
                        <div data-testid="composer-more" x-show="moreOpen" x-cloak role="menu" aria-label="Mais ações" x-on:keydown.escape.window.capture="closeMoreMenu($event)" class="absolute bottom-full start-0 z-20 mb-2 w-64 max-w-[80vw] overflow-hidden rounded-lg border border-line bg-surface py-1 text-sm shadow-2">
                            <button type="button" role="menuitem" x-show="mode === 'reply'" x-on:click="moreAttach()" class="flex min-h-11 w-full items-center gap-3 px-3 text-start text-ink hover:bg-muted focus-visible:bg-muted"><flux:icon.paper-clip variant="mini" class="size-5 text-ink-3" />Anexar arquivo</button>
                            <button type="button" role="menuitem" x-on:click="moreQuick()" class="flex min-h-11 w-full items-center gap-3 px-3 text-start text-ink hover:bg-muted focus-visible:bg-muted"><flux:icon.bolt variant="mini" class="size-5 text-ink-3" />Respostas rápidas</button>
                            <button type="button" role="menuitem" x-show="mode === 'note'" x-cloak x-on:click="moreMention()" class="flex min-h-11 w-full items-center gap-3 px-3 text-start text-ink hover:bg-muted focus-visible:bg-muted"><flux:icon.at-symbol variant="mini" class="size-5 text-ink-3" />Mencionar colega</button>
                            @unless ($noteOnly)
                                <button type="button" role="menuitem" x-show="mode === 'reply'" x-on:click="moreMode()" class="flex min-h-11 w-full items-center gap-3 px-3 text-start text-ink hover:bg-muted focus-visible:bg-muted"><flux:icon.lock-closed variant="mini" class="size-5 text-warn" />Nota privada</button>
                                <button type="button" role="menuitem" x-show="mode === 'note'" x-cloak x-on:click="moreMode()" class="flex min-h-11 w-full items-center gap-3 px-3 text-start text-ink hover:bg-muted focus-visible:bg-muted"><flux:icon.chat-bubble-left variant="mini" class="size-5 text-ink-3" />Mensagem ao cliente</button>
                            @endunless
                        </div>
                        <div data-testid="quick-replies-popover" x-show="quickMenuOpen" x-cloak class="absolute bottom-full start-0 z-20 mb-2 w-72 max-w-[80vw] max-h-80 overflow-y-auto rounded-lg border border-line bg-surface text-sm shadow-2">
                            <p class="border-b border-line px-3 py-2 text-xs font-semibold text-ink-2">Respostas rápidas</p>
                            <template x-for="reply in quickList" x-bind:key="reply.id">
                                <button type="button" class="flex w-full gap-2 px-3 py-2 text-start hover:bg-surface-2 focus-visible:bg-surface-2" x-on:click="insertQuickReply(reply.body)">
                                    <code class="shrink-0 font-semibold" x-text="'/' + reply.shortcut"></code>
                                    <span class="truncate text-ink-2" x-text="reply.body"></span>
                                </button>
                            </template>
                            <p x-show="quickEmpty" class="px-3 py-3 text-ink-3">Nenhuma resposta rápida. Cadastre em Configuração.</p>
                        </div>
                    </div>

                    <div class="relative min-w-0 flex-1 order-first basis-full @md:order-none @md:basis-0 pointer-coarse:order-none pointer-coarse:basis-0" x-data="typingPresence($wire, {{ $ticket->id }})" x-on:composer-mode.window="$event.detail === 'note' && stop()">
                        {{-- Listas do compositor: balões por cima da conversa (absolute bottom-full), sem mudar a altura do rodapé. --}}
                        {{-- Lista do `/` (os dois modos): filtra no navegador (resources/js/quick-reply-search.js). Setas e Enter só valem com ela aberta. --}}
                        <ul id="quick-reply-list" x-show="quickOpen" x-cloak role="listbox" tabindex="-1" aria-label="Respostas rápidas" x-on:keydown.escape.window.capture="closeQuickList($event)" class="absolute bottom-full inset-x-0 z-20 mb-2 max-h-72 divide-y divide-line overflow-y-auto rounded-lg border border-line bg-surface text-sm shadow-lg">
                            <template x-for="(item, index) in quickItems" x-bind:key="item.id">
                                <li role="option" x-bind:id="item.domId" x-bind:aria-selected="quickActive === index" x-bind:class="quickActive === index ? 'bg-surface-2' : ''" x-on:mousedown.prevent x-on:click="pickQuickReply(item)" class="flex cursor-pointer gap-2 px-3 py-2 hover:bg-surface-2"><code class="shrink-0 font-semibold" x-text="item.label"></code><span class="truncate text-ink-2" x-text="item.body"></span></li>
                            </template>
                        </ul>
                        <p class="sr-only" role="status" aria-live="polite" x-text="quickStatus"></p>
                        {{-- Lista do @ (só no modo nota): ver resources/js/composer-mode.js e mention-search.js. Setas e Enter só valem com ela aberta. --}}
                        <ul id="mention-list" x-show="mentionOpen" x-cloak role="listbox" tabindex="-1" aria-label="Mencionar colega" x-on:keydown.escape.window.capture="closeMention($event)" class="absolute bottom-full inset-x-0 z-20 mb-2 max-h-72 divide-y divide-line overflow-y-auto rounded-lg border border-line bg-surface text-sm shadow-lg">
                            <template x-for="(item, index) in mentionItems" x-bind:key="item.id">
                                <li role="option" x-bind:id="item.domId" x-bind:aria-selected="mentionActive === index" x-bind:class="mentionActive === index ? 'bg-surface-2' : ''" x-on:mousedown.prevent x-on:click="pickMention(item)" class="cursor-pointer px-3 py-2 text-ink hover:bg-surface-2" x-text="item.name"></li>
                            </template>
                        </ul>
                        <p class="sr-only" role="status" aria-live="polite" x-text="mentionStatus"></p>
                        {{-- 40 px numa linha, a altura dos botões ao lado (alinhados pela base); cresce sozinho com o texto, sem alça de redimensionar. --}}
                        <flux:textarea wire:model="draft" rows="auto" resize="none" class="max-h-[40dvh] py-[9px]!" placeholder="Escreva uma resposta" x-bind:placeholder="placeholder" aria-label="Mensagem" x-bind:aria-label="mode === 'note' ? 'Nota privada' : 'Mensagem'" aria-autocomplete="list" x-bind:aria-controls="listControls" x-bind:aria-activedescendant="listActiveId" x-on:keydown="mentionKey($event)" x-on:input="$event.isTrusted && mode === 'reply' && input($event.target.value)" x-on:blur="stop()" x-on:keydown.enter="enter($event, uploading)" />
                        {{-- Perto do limite do servidor (90 %): o contador avisa antes do envio; passou, fica em danger. --}}
                        <p data-testid="composer-counter" x-show="nearLimit" x-cloak x-text="counter" x-bind:class="overLimit ? 'text-danger' : 'text-ink-3'" class="mt-1 text-end text-xs tabular-nums"></p>
                        @error('draft')
                            <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                    @if ($attachments === [])
                        <flux:button wire:key="composer-mic" type="button" variant="subtle" icon="microphone" class="@max-md:ms-auto" aria-label="Gravar áudio" title="Gravar áudio" x-show="mode === 'reply' && !filled && canRecord" x-on:click="$dispatch('voice-start')" />
                        <flux:button wire:key="composer-send-filled" type="submit" variant="primary" icon="paper-airplane" class="@max-md:ms-auto" aria-label="Enviar" title="Enviar" x-show="mode === 'reply' && (filled || !canRecord)" x-bind:disabled="uploading > 0 || !filled" />
                    @else
                        <flux:button wire:key="composer-send-attached" type="submit" variant="primary" icon="paper-airplane" class="@max-md:ms-auto" aria-label="Enviar" title="Enviar" x-show="mode === 'reply'" x-bind:disabled="uploading > 0" />
                    @endif
                    {{-- No toque vira só o ícone (o nome fica para o leitor de tela): o campo da nota ganha a largura. --}}
                    <button type="submit" x-show="mode === 'note'" x-cloak class="@max-md:ms-auto inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-lg bg-warn px-4 pointer-coarse:size-11 pointer-coarse:px-0 text-sm font-medium text-warn-foreground hover:brightness-95 disabled:opacity-50" x-bind:disabled="uploading > 0"><flux:icon.check variant="mini" class="size-5 pointer-fine:hidden" /><span class="pointer-coarse:sr-only">Salvar nota</span></button>
                    </div>
                </form>
            </div>
        @elseif (! $ticket->channel->active)
            <p class="text-center text-sm text-ink-3" role="status">Canal desativado. Reative para responder.</p>
        @elseif ($inTriage)
            {{-- Só a faixa "Em triagem automática" da conversa. --}}
        @elseif ($ticket->assigned_user_id === null)
            <p class="text-center text-sm text-ink-3">Assuma a conversa para responder.</p>
        @else
            <p class="text-sm text-ink-2">Conversa de {{ $ownerName }}</p>
        @endif
    </div>
</footer>
