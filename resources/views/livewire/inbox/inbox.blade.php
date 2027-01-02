{{-- `$tz` é usado pelo `partials/header` e pelo `x-ticket-details`. --}}
@php
    $tz = config('app.display_timezone');
@endphp

<div
    data-open-ticket="{{ $ticketId }}"
    @if ($shortcuts) data-queue-keys @endif
    class="grid min-h-0 flex-1 grid-cols-1 bg-surface lg:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)] {{ $ticket ? 'xl:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)_var(--details-w,320px)]' : 'xl:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)]' }}"
    x-data="ticketDetails"
    x-bind:style="details ? '' : '--details-w: 0px'"
    @unless ($ticket) x-bind:class="pending ? 'xl:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)_var(--details-w,320px)]!' : ''" @endunless
    x-effect="syncOpenTicket()"
    data-client-presence="{{ json_encode($clientPresence, JSON_THROW_ON_ERROR) }}"
    data-presence-ttl="{{ config('presence.state_ttl_seconds') }}"
>
    {{-- Limpeza dos rascunhos vencidos ou de ticket encerrado, uma vez por carga (resources/js/composer-mode.js) --}}
    <div class="hidden" x-data="draftCleanup($wire, {{ auth()->id() }})"></div>
    {{-- Websocket: só o evento do ticket aberto (ou do contato dele) relê o Inbox (resources/js/inbox-events.js) --}}
    <div class="hidden" x-data="inboxEvents" data-contact-id="{{ $ticket?->contact_id }}"></div>

    {{-- Com conversa aberta, o Tab não precisa atravessar todos os cards da Fila (um por ticket aberto). --}}
    @if ($ticket)
        <a href="#conversa" wire:key="skip-to-conversation" class="sr-only focus:not-sr-only focus:absolute focus:start-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-surface focus:px-3 focus:py-2 focus:text-sm focus:text-ink focus:shadow-md focus:outline-2 focus:outline-accent-content">Pular para a conversa</a>
    @endif

    {{-- Lista: componente próprio (inbox.queue); o destaque do card aberto é do navegador (store openTicket). --}}
    <livewire:inbox.queue :open-ticket-id="$ticketId" wire:key="queue" />

    {{-- Conversa --}}
    {{-- `@container`: o cabeçalho e o compositor mudam pela largura desta coluna (muda com a sidebar aberta ou fechada e com o painel de detalhes), não pela da janela. --}}
    <section id="conversa" wire:transition="conversa" aria-label="Conversa" data-testid="conversation-column" class="@container relative flex min-h-0 flex-col bg-canvas {{ $ticket ? '' : 'hidden lg:flex' }}" x-bind:class="pendingClass" x-bind:data-pending="pendingAttr" x-bind:inert="pending">
        @if ($ticket)
            @include('livewire.inbox.partials.header')

            @if ($ticket->status === \App\Enums\TicketStatus::ENCERRADO)
                @php
                    $closeLabel = $ticket->closeReason?->name ?? $ticket->closed_reason?->screenLabel();
                    $closeText = $ticket->closeReason === null && $ticket->closed_reason?->saysClosed() ? $closeLabel : implode(' · ', array_filter(['Encerrada', $closeLabel]));
                @endphp
                <div wire:key="conversation-closed" class="flex items-center gap-3 border-b border-line bg-ok-soft px-4 py-2 text-xs text-ok">
                    {{-- A região viva é só o texto: com o botão dentro, o anúncio leria "Reabrir, botão". --}}
                    <div class="min-w-0 flex-1" role="status">
                    {{-- No celular cada frase numa linha (motivo longo reticente), para a faixa não passar de 2; o resumo fica só nos Detalhes. --}}
                    <p><span class="max-lg:block max-lg:truncate">{{ $closeText }}.</span> <span class="max-lg:block">Se o cliente escrever de novo, abre outra conversa.</span></p>
                    @if ($ticket->close_summary)
                        <p class="mt-0.5 max-h-16 overflow-y-auto break-words text-ink-2 max-lg:hidden">{{ $ticket->close_summary }}</p>
                    @endif
                    </div>
                    @if ($canReopen)
                        {{-- Uma instrução só no wire:click (build CSP); o foco do campo vem do evento composer-focus da ação. --}}
                        <flux:button type="button" size="xs" icon="arrow-uturn-left" class="shrink-0 pointer-coarse:min-h-11 pointer-coarse:min-w-11" wire:click="reopen" wire:loading.attr="disabled" wire:target="reopen">Reabrir</flux:button>
                    @endif
                </div>
            @endif

            @include('livewire.inbox.partials.transfer')
            @include('livewire.inbox.partials.close')

            @if ($ticket->status === \App\Enums\TicketStatus::PENDENTE)
                <div wire:key="conversation-pending" class="border-b border-line bg-surface px-4 py-2 text-xs text-ink-2" role="status">Em triagem automática: a Automação ainda conduz esta conversa. Você pode ler e transferir.</div>
            @endif

            @if ($previous)
                <div wire:key="conversation-previous" class="border-b border-line px-4 py-1.5 text-xs">
                    <flux:button type="button" size="xs" variant="subtle" icon="arrow-left" wire:click="goBack">Voltar à conversa anterior ({{ $previous->protocol ?? '#'.$previous->id }})</flux:button>
                </div>
            @endif

            @if ($notice)
                <div wire:key="conversation-notice" class="border-b border-warn-line bg-warn-soft px-4 py-2 text-sm text-warn" role="alert">{{ $notice }}</div>
            @endif

            {{-- O "Ir para o fim" fica fora da lista que rola (resources/js/talk-scroll.js); `data-ticket` zera o contador ao trocar de conversa. --}}
            <div wire:key="conversation-talk" class="relative flex min-h-0 flex-1 flex-col" x-data="talkScroll" data-ticket="{{ $ticket->id }}">
            <div wire:key="conversation-talk-list" x-ref="talk" x-on:scroll.passive="onScroll()" class="vt-talk-list flex min-h-0 flex-1 flex-col-reverse overflow-y-auto bg-talk px-2 py-4 sm:px-4">
                {{-- Coluna de leitura: a rolagem e a largura ficam na área da conversa, que acompanha a tela. --}}
                <div data-testid="reading-column" data-decode class="relative flex flex-col-reverse w-full has-[[data-empty-state]]:min-h-full">
                    {{-- Primeiro filho de um `flex-col-reverse` fica no fim da conversa: o "digitando…" do cliente, como uma bolha dele. --}}
                    {{-- Região viva permanente (como a do composer): o leitor de tela só anuncia o texto que muda numa região que já estava no DOM; o `x-show` fica no filho. --}}
                    <div role="status" aria-live="polite">
                        <div x-cloak x-show="$store.clientPresence.label({{ $ticket->id }})" class="flex justify-start pt-2">
                            <div class="animate-pulse rounded-lg bg-surface px-2.5 py-1.5 shadow-[0_1px_0.5px_rgb(0_0_0/0.13)] text-sm font-medium text-accent-content" x-text="$store.clientPresence.label({{ $ticket->id }})"></div>
                        </div>
                    </div>
                    {{-- Mensagem nova do cliente anunciada ao leitor de tela (resources/js/arrival-announcer.js); `sr-only`, fora do fluxo. --}}
                    <div wire:key="arrival-{{ $ticket->id }}" x-data="arrivalAnnouncer({{ $ticket->id }})" role="status" aria-live="polite" class="sr-only" x-text="text"></div>
                    <livewire:inbox.transcript :ticket-id="$ticket->id" :key="'transcript-'.$ticket->id" />
                    {{-- Onde o efeito de chegada desenha (resources/js/decode-talk.js), fora do alcance do morph. --}}
                    <div wire:key="decode-layer" wire:ignore data-decode-layer aria-hidden="true"></div>
                </div>
            </div>
            <button type="button" data-testid="talk-to-end" x-show="away" x-cloak x-on:click="toEnd()" x-bind:aria-label="label" class="absolute bottom-3 end-3 z-10 flex size-11 items-center justify-center rounded-full border border-line bg-surface text-ink-2 shadow-2 hover:text-ink">
                <flux:icon.chevron-down variant="mini" class="size-5" />
                <span x-show="hasFresh" x-text="fresh" aria-hidden="true" class="absolute -end-1 -top-1 min-w-5 rounded-full bg-accent px-1 text-center text-xs font-semibold tabular-nums text-accent-foreground"></span>
            </button>
            </div>

            @include('livewire.inbox.partials.composer')
        @else
            @include('livewire.inbox.partials.summary')
        @endif

        {{-- Espera da conversa clicada: a de antes esmaece e o esqueleto entra no clique. --}}
        <div wire:key="conversation-wait" class="contents">
            <x-conversation-skeleton />
        </div>
    </section>
    {{-- Fora da coluna: ela fica `inert` na espera (sem `aria-busy`: as regiões vivas dela, o digitando e as mensagens novas, seriam seguradas), e o leitor de tela precisa ouvir este aviso. --}}
    <p role="status" class="sr-only" x-text="pendingText"></p>

    @if ($shortcuts)
        @include('livewire.inbox.partials.shortcuts-help')
    @endif

    {{-- A folha do atendimento anterior (aberta pelo cartão de "Atendimentos anteriores"): fora do <aside> dos detalhes, que some e volta com a conversa. --}}
    <livewire:inbox.previous-ticket :key="'previous-ticket'" />

    {{-- Detalhes --}}
    @if ($ticket)
        <x-ticket-details :ticket="$ticket" :tz="$tz" :can-transfer="$canTransfer" :can-close="$canClose" />
    @else
        {{-- Sem conversa aberta não há painel: na espera da primeira, o esqueleto já ocupa o lugar dele. --}}
        <div wire:key="details-wait" data-testid="details-wait" x-cloak x-show="pending && details" class="relative overflow-hidden border-s border-line max-xl:hidden"><x-conversation-skeleton details /></div>
    @endif
</div>
