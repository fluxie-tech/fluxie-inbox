{{-- Avisa o servidor se a aba está visível (o visto da equipe só vale com a aba aberta); ver resources/js/transcript-visibility.js.
     Só no Inbox: ele grava `$wire.visible`, que existe no componente Transcript e não em History\Index (somente leitura). --}}
@unless ($readonly)
    <span wire:key="transcript-visibility" x-data="transcriptVisibility" hidden aria-hidden="true"></span>
@endunless

{{-- Segura o canal `private-ticket.N` enquanto esta conversa está na tela e o solta ao trocar (resources/js/ticket-presence.js). --}}
<span wire:key="ticket-channel-{{ $ticketId }}" x-data="ticketChannel({{ $ticketId }})" hidden aria-hidden="true"></span>

@php
    if (isset($pages)) {
        // O casco do Inbox: as bolhas vêm das páginas (`TranscriptPage`), cada uma com o seu intervalo; aqui só o que é da conversa inteira.
        $timeline = [];
        $isEmpty = $empty;
    } else {
        // Histórico: uma conversa só, sem páginas, já montada em `HistoryTicketView` (`$conversation`, `$quoted` e `$tz` vêm de quem inclui).
        $timeline = $conversation;
        // Só dia e evento de sistema não é conversa: o estado vazio continua.
        $isEmpty = collect($timeline)->doesntContain(fn ($row) => in_array($row->kind, ['message', 'note'], true));
    }
@endphp

{{-- Um só componente para os menus da conversa (resources/js/conversation-context-menu.js): o menu de ações da mensagem e a barra de
     reações, únicos, leem os `data-*` da bolha em foco; no botão direito, na bolha com menu abre o de ações; no texto selecionado, o
     "Copiar" daqui. Link, imagem, vídeo, arquivo e campo ficam com o menu do navegador. Os menus são `fixed`: dentro da área rolável da
     conversa seriam cortados pelo `overflow` e passariam por baixo do campo de resposta. --}}
<div
    @class(['flex flex-1 flex-col justify-center' => $isEmpty])
    x-data="conversationContextMenu"
    x-on:contextmenu="onContextMenu($event)"
    x-on:contextmenu.window="outside($event)"
    x-on:click="onClick($event)"
    x-on:mouseover="track($event)"
    x-on:focusin="track($event)"
    x-on:mouseleave="untrack()"
    x-on:keydown="onKeydown($event)"
    x-on:touchstart.passive="swipeStart($event)"
    x-on:touchmove.passive="swipeMove($event)"
    x-on:touchend="swipeEnd()"
    x-on:touchcancel="swipeEnd()"
    x-on:keydown.escape.window.capture="escape($event)"
    x-on:scroll.window.capture.passive="closeAll()"
    x-on:resize.window="closeAll()"
    x-on:confirm-cancelled="confirmCancelled($event)"
>
    <div data-selection-menu x-ref="menu" x-cloak x-show="open" x-bind:style="style" x-bind:class="placed && open ? 'opacity-100 scale-100' : 'opacity-0 scale-95'" x-transition:leave="transition duration-(--duration-fast) ease-(--ease-out) pointer-events-none" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" x-on:click.outside="open = false" x-on:click="open = false" role="menu" class="fixed z-50 min-w-36 rounded-md border border-line bg-surface p-1 text-xs shadow-md transition duration-(--duration-fast) ease-(--ease-out)">
        <button type="button" role="menuitem" x-on:click="copySelection()" class="flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><flux:icon.document-duplicate variant="mini" class="size-4 text-ink-3" />Copiar</button>
    </div>

    @if (! $readonly)
        {{-- Menu de ações da mensagem, único: os itens leem `target`, o `dataset` da bolha em foco. --}}
        <div wire:key="message-actions" data-message-actions x-ref="actions" x-cloak x-show="actionsOpen" x-bind:style="actionsStyle" x-bind:class="actionsPlaced && actionsOpen ? 'opacity-100 scale-100' : 'opacity-0 scale-95'" x-transition:leave="transition duration-(--duration-fast) ease-(--ease-out) pointer-events-none" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" x-on:click.outside="outsideActions($event)" x-on:click="closeActions()" role="menu" class="fixed z-50 min-w-36 rounded-md border border-line bg-surface p-1 text-xs shadow-md transition duration-(--duration-fast) ease-(--ease-out)">
            <div x-show="target.react" class="flex gap-0.5 rounded-full border border-line bg-canvas px-1 py-0.5" role="group" aria-label="Reagir">
                @foreach (\App\Services\Inbox\ReactToMessage::EMOJIS as $emoji)
                    <button type="button" role="menuitem" x-on:click="react('{{ $emoji }}')" class="rounded px-1 py-0.5 text-base hover:bg-canvas">{{ $emoji }}</button>
                @endforeach
            </div>
            <button type="button" role="menuitem" x-on:click="reply()" class="mt-1 flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><flux:icon.arrow-uturn-left variant="mini" class="size-4 text-ink-3" />Responder</button>
            <button type="button" role="menuitem" x-show="target.hasText" x-on:click="copy()" class="flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><flux:icon.document-duplicate variant="mini" class="size-4 text-ink-3" />Copiar</button>
            <button type="button" role="menuitem" x-show="target.note" x-on:click="noteFrom()" class="flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><flux:icon.chat-bubble-bottom-center-text variant="mini" class="size-4 text-ink-3" />Adicionar texto às notas</button>
            <button type="button" role="menuitem" x-on:click.stop="info = ! info" x-bind:aria-expanded="info" class="flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><flux:icon.information-circle variant="mini" class="size-4 text-ink-3" />Dados da mensagem</button>
            <dl x-cloak x-show="info" class="mx-2 mb-1 space-y-0.5 border-l-2 border-line ps-2 tabular-nums text-xs text-ink-3">
                <div x-show="target.out" class="flex justify-between gap-3"><dt>Enviada</dt><dd x-text="target.sent"></dd></div>
                <div x-show="! target.out" class="flex justify-between gap-3"><dt>Recebida</dt><dd x-text="target.sent"></dd></div>
                <div x-show="target.delivered" class="flex justify-between gap-3"><dt>Entregue</dt><dd x-text="target.delivered"></dd></div>
                <div x-show="target.read" class="flex justify-between gap-3"><dt>Lida</dt><dd x-text="target.read"></dd></div>
            </dl>
            <button type="button" role="menuitem" x-show="target.edit" x-on:click="startEdit()" class="flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><flux:icon.pencil-square variant="mini" class="size-4 text-ink-3" />Editar</button>
            <button type="button" role="menuitem" x-show="target.revoke" x-on:click="revoke()" data-confirm="Apagar esta mensagem para todos? O cliente deixa de vê-la; o painel guarda o original." data-confirm-label="Apagar para todos" data-confirm-tone="danger" class="mt-1 flex w-full items-center gap-2 rounded border-t border-line px-2 py-1 pt-1.5 text-start text-danger hover:bg-canvas"><flux:icon.trash variant="mini" class="size-4" />Apagar para todos</button>
        </div>

        {{-- Barra de reações, única: abre ao lado da carinha da bolha em foco (`placeBar`). --}}
        <div wire:key="quick-react-bar" data-testid="quick-react-bar" x-ref="bar" x-cloak x-show="barOpen" x-bind:style="barStyle" x-transition:enter="transition duration-(--duration-fast) ease-(--ease-out)" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition duration-(--duration-fast) ease-(--ease-out) pointer-events-none" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" x-on:click.outside="outsideBar($event)" role="group" aria-label="Reagir" class="fixed z-50 flex gap-0.5 rounded-full border border-line bg-surface px-1 py-0.5 shadow-sm">
            @foreach (\App\Services\Inbox\ReactToMessage::EMOJIS as $emoji)
                <button type="button" data-testid="quick-react-emoji" x-on:click="react('{{ $emoji }}')" class="rounded px-1 text-base hover:bg-canvas">{{ $emoji }}</button>
            @endforeach
        </div>

        {{-- Menu e reação flutuantes, um par para a conversa inteira: seguem o mouse sobre a bolha (`track`). `span` aria-hidden: o mouse não leva foco a eles; o teclado usa o botão mínimo da bolha. --}}
        <span wire:key="float-menu" wire:ignore.self data-float="menu" aria-hidden="true" x-cloak x-bind:style="floatMenuStyle" x-bind:class="floatRound ? 'float-btn float-btn--round' : 'float-btn'"></span>
        <span wire:key="float-react" wire:ignore.self data-float="react" aria-hidden="true" x-cloak x-bind:style="floatReactStyle" class="float-btn float-btn--react"></span>
    @endif

@if (isset($pages))
    {{-- Em invólucros permanentes com chave: os marcadores de morph seguem ligados e o bloco condicional não desloca as páginas. --}}
    <div wire:key="load-older-slot" class="contents">
        @if ($hasMore)
            {{-- Fora da ancoragem: o bloco no topo da lista não pode ser a âncora, senão o redesenho tardio (onda do áudio) depois que a ancoragem volta leva a vista até ele. --}}
            <div class="flex justify-center py-2 [overflow-anchor:none]" x-data="loadOlder">
                <flux:button size="sm" variant="subtle" x-on:click="run()" data-testid="load-older">Ver mensagens anteriores</flux:button>
            </div>
        @elseif ($capped)
            <flux:text size="sm" class="py-2 text-center" data-testid="load-older-capped">Para ver mensagens mais antigas, abra a conversa no Histórico depois de encerrar.</flux:text>
        @endif
    </div>

    <div wire:key="transcript-empty" class="contents">
        @if ($empty)
            <x-empty-state compact icon="chat-bubble-left-right" title="Nenhuma mensagem neste atendimento ainda." />
        @endif
    </div>

    @foreach ($pages as $page)
        <livewire:inbox.transcript-page :key="'page-'.$page['id'].($page['to'] === null ? '' : '-s').($loop->first ? '' : '-l')" :ticket-id="$ticketId" :page-id="$page['id']" :from="$page['from']" :to="$page['to']" :highlight-notes-after="$newestNoteId" :oldest="$loop->first" :anchor-floor="$page['to'] === null ? $newestId : 0" :newest-id="$page['to'] === null ? $liveBase : null" />
    @endforeach
@else
    @if ($isEmpty)
        <x-empty-state compact icon="chat-bubble-left-right" title="Nenhuma mensagem neste atendimento ainda." />
    @endif

    @include('livewire.inbox.timeline', ['timeline' => $timeline, 'quoted' => $quoted, 'hasLead' => false])
@endif
</div>
