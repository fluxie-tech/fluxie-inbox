@php
    $tz = config('app.display_timezone');
@endphp

<div
    class="grid min-h-0 flex-1 grid-cols-1 bg-surface lg:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)] {{ $ticket ? 'xl:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)_var(--details-w,320px)]' : '' }}"
    x-data="ticketDetails"
    x-bind:style="details ? '' : '--details-w: 0px'"
    {{-- Com uma conversa aberta as barras do celular somem, como no Inbox (app.css). --}}
    @if ($ticket) data-conversation-open @endif
>
    {{-- Busca e lista --}}
    <section class="flex min-h-0 flex-col border-e border-line {{ $ticket ? 'hidden lg:flex' : '' }}">
        <header class="space-y-3 border-b border-line p-4">
            <h1 class="text-base font-semibold text-ink max-lg:sr-only">Histórico</h1>

            @if ($filteredContact)
                <flux:badge wire:key="history-contact-filter" size="sm" data-testid="history-contact-filter">
                    Contato: {{ $filteredContact }}
                    <flux:badge.close wire:click="$set('contactId', null)" aria-label="Remover filtro de contato" />
                </flux:badge>
            @endif

            <div wire:key="history-search" class="flex items-start gap-2">
                <flux:input class="min-w-0 flex-1" icon="magnifying-glass" aria-label="Buscar no histórico" placeholder="Contato, protocolo ou texto" wire:model.live.debounce.400ms="q" clearable />

                {{-- Os filtros moram num popover: ficam só a busca e o botão. Os campos só valem ao aplicar: "Aplicar", Esc ou clique fora com mudança enviam tudo de uma vez; "Limpar" volta ao padrão. --}}
                <x-popover id="history-filters" label="Filtros do histórico" class="shrink-0">
                    <x-slot:trigger>
                        @php
                            $filtersLabel = $activeFilters > 0 ? 'Filtros · '.$activeFilters : 'Filtros';
                        @endphp
                        <flux:button size="base" :variant="$filtersLabel === 'Filtros' ? 'subtle' : 'filled'" icon="adjustments-horizontal" data-popover-trigger x-on:click="toggle" x-bind:aria-expanded="open" aria-controls="history-filters">{{ $filtersLabel }}</flux:button>
                    </x-slot:trigger>

                    <div class="grid grid-cols-2 gap-2">
                        <flux:input type="date" size="sm" label="De" wire:model="from" />
                        <flux:input type="date" size="sm" label="Até" wire:model="to" />

                        <flux:select size="sm" wire:model="sectorId" label="Setor">
                            <flux:select.option value="">Todos</flux:select.option>
                            @foreach ($sectors as $sector)
                                <flux:select.option :value="$sector->id">{{ $sector->name }}{{ $sector->trashed() ? ' (apagado)' : '' }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:select size="sm" wire:model="outcome" label="Motivo">
                            <flux:select.option value="">Todos</flux:select.option>
                            @foreach ($outcomes as $item)
                                <flux:select.option :value="$item->id">{{ $item->name }}{{ $item->active ? '' : ' (desativado)' }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        @if ($agents !== null)
                            <flux:select size="sm" wire:model="userId" label="Atendente" class="col-span-2">
                                <flux:select.option value="">Todos</flux:select.option>
                                @foreach ($agents as $agent)
                                    <flux:select.option :value="$agent->id">{{ $agent->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif
                    </div>

                    <div class="mt-3 flex justify-end gap-2">
                        <flux:button size="sm" variant="subtle" wire:click="clearFilters" x-on:click="reset">Limpar</flux:button>
                        <flux:button size="sm" variant="primary" x-on:click="apply">Aplicar</flux:button>
                    </div>
                </x-popover>
            </div>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto">
            <x-skeleton-rows wire:loading.delay wire:target="q,$refresh,clearFilters" />

            <div wire:loading.remove.delay wire:target="q,$refresh,clearFilters">

            @forelse ($tickets as $item)
                <button
                    type="button"
                    wire:click="select({{ $item->id }})"
                    wire:key="history-{{ $item->id }}"
                    class="flex w-full items-start gap-3 px-4 py-3 text-start hover:bg-canvas {{ $ticketId === $item->id ? 'bg-canvas' : '' }}"
                >
                    <x-avatar :src="$item->contact->avatarUrl()" :name="$item->contact->label()" shape="round" size="lg" decorative />

                    <span class="min-w-0 flex-1">
                        <span class="flex items-baseline justify-between gap-2">
                            <span class="truncate text-sm font-semibold text-ink">{{ $item->contact->label() }}</span>
                            <span class="tabular-nums text-xs text-ink-3">{{ $item->closed_at?->timezone($tz)->format('d/m/Y') }}</span>
                        </span>
                        <x-contact-chips :contact="$item->contact" testid="history-chip" class="mt-0.5" />
                        <span class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-ink-2">
                            <span class="min-w-0 break-words">{{ $item->protocol }} · {{ $item->sector?->name ?? 'Sem setor' }}</span>
                            @if ($item->closeReason)
                                <x-status-badge tone="neutral">{{ $item->closeReason->name }}</x-status-badge>
                            @elseif ($item->closed_reason)
                                <x-status-badge tone="neutral">{{ $item->closed_reason->label() }}</x-status-badge>
                            @endif
                        </span>
                        @if ($item->assignee)
                            <span class="block truncate text-xs text-ink-3">{{ $item->assignee->name }}</span>
                        @endif
                    </span>
                </button>
            @empty
                <x-empty-state icon="archive-box" title="Nenhum ticket encerrado com esses filtros." description="Ajuste o período ou os filtros." />
            @endforelse
            </div>

            @if ($tickets->hasPages())
                <div class="border-t border-line p-3">{{ $tickets->links() }}</div>
            @endif
        </div>
    </section>

    {{-- Conversa --}}
    <section class="@container flex min-h-0 flex-col bg-canvas {{ $ticket ? '' : 'hidden lg:flex' }}">
        @if ($ticket)
            {{-- Abaixo de `lg`: uma barra (Voltar, avatar, nome, Detalhes só com o ícone) e a linha do protocolo; as etiquetas ficam nos detalhes. --}}
            <header class="flex items-center gap-2 border-b border-line bg-surface px-3 py-1.5 lg:gap-3 lg:px-4 lg:py-3">
                <flux:button variant="subtle" size="sm" icon="arrow-left" class="lg:hidden" wire:click="$set('ticketId', null)" aria-label="Voltar para a lista" />
                <x-avatar :src="$ticket->contact->avatarUrl()" :name="$ticket->contact->label()" shape="round" size="lg" decorative />

                <div class="min-w-0 flex-1">
                    <p data-testid="header-title" class="truncate text-base font-semibold text-ink">{{ $ticket->contact->label() }}</p>
                    <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
                        <x-conversation-header-line :ticket="$ticket" :tz="$tz" :show-channel="$showChannel" />
                    </div>
                    <x-contact-chips :contact="$ticket->contact" testid="history-panel-chip" class="mt-0.5 max-lg:hidden" />
                </div>

                <flux:button size="sm" variant="subtle" icon="information-circle" class="lg:hidden" x-on:click="sheet = true" aria-controls="ticket-details" aria-label="Detalhes" title="Detalhes" />
                <flux:button size="sm" variant="subtle" icon="information-circle" class="max-lg:hidden xl:hidden" x-on:click="sheet = true" aria-controls="ticket-details">Detalhes</flux:button>
                <flux:button size="sm" variant="subtle" icon="information-circle" class="max-xl:hidden" x-on:click="toggle()" aria-controls="ticket-details" x-bind:aria-expanded="details.toString()" x-bind:aria-label="details ? 'Recolher detalhes' : 'Mostrar detalhes'" />
            </header>

            <div class="border-b border-line bg-surface-2 px-4 py-2 text-xs text-ink-2" role="status">
                Encerrado em {{ $ticket->closed_at?->timezone($tz)->format('d/m/Y \à\s H:i') }}@if ($closer) por {{ $closer }}@endif
                · duração {{ (int) $ticket->opened_at->diffInMinutes($ticket->closed_at, true) }} min
                @if ($ticket->closeReason)
                    <x-status-badge tone="neutral">{{ $ticket->closeReason->name }}</x-status-badge>
                @elseif ($ticket->closed_reason)
                    <x-status-badge tone="neutral">{{ $ticket->closed_reason->label() }}</x-status-badge>
                @endif
            </div>

            @if ($hasMore)
                <div class="border-b border-warn-line bg-warn-soft px-4 py-2 text-xs text-warn" role="status">
                    Mostrando as últimas {{ $limit }} mensagens desta conversa.
                </div>
            @endif

            <div class="flex min-h-0 flex-1 flex-col-reverse overflow-y-auto bg-talk px-4 py-4">
                <div data-testid="reading-column" class="w-full has-[[data-empty-state]]:flex has-[[data-empty-state]]:min-h-full has-[[data-empty-state]]:flex-col">
                    @include('livewire.inbox.transcript', ['conversation' => $conversation, 'quoted' => $quoted, 'tz' => $tz, 'readonly' => true])
                </div>
            </div>
        @else
            <p class="m-auto p-6 text-center text-sm text-ink-3">Escolha um ticket encerrado para ver a conversa.</p>
        @endif
    </section>

    {{-- Detalhes --}}
    @if ($ticket)
        <x-ticket-details :ticket="$ticket" :tz="$tz" :readonly="true" :events="$events" :timeline="$timeline" />
    @endif

    {{-- A janela do "Conversar" do painel de detalhes (a raiz dela sai do fluxo da grade). --}}
    <livewire:inbox.new-conversation defer :key="'new-conversation'" />
</div>
