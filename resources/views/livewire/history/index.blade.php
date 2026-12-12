@php
    $tz = config('app.display_timezone');
@endphp

<div
    class="grid min-h-0 flex-1 grid-cols-1 bg-surface"
    x-data="ticketDetails"
    data-history-panel
    x-effect="syncPanel()"
    {{-- Com uma conversa aberta as barras do celular somem, como no Inbox (app.css). --}}
    @if ($ticket) data-conversation-open @endif
>
    {{-- Busca e lista: a partir de `lg` é uma tabela de largura total e continua atrás do painel da conversa; abaixo de `lg` a conversa aberta ocupa a tela e a lista sai de cena. --}}
    <section class="flex min-h-0 flex-col {{ $ticket ? 'max-lg:hidden' : '' }}">
        <header class="border-b border-line p-4">
            <h1 class="mb-3 text-base font-semibold text-ink max-lg:sr-only">Histórico</h1>

            {{-- Os filtros aplicam na hora, como os da Auditoria; os presets do período só escolhem o "De", e "Personalizado" mostra as datas. Abaixo de `lg` ficam à vista a busca e o período; o resto vai para "Mais filtros". --}}
            <div class="flex flex-wrap items-end gap-2">
                @if ($filteredContact)
                    <div wire:key="history-contact-filter" class="basis-full">
                        <flux:badge size="sm" data-testid="history-contact-filter">
                            Contato: {{ $filteredContact }}
                            <flux:badge.close wire:click="$set('contactId', null)" aria-label="Remover filtro de contato" />
                        </flux:badge>
                    </div>
                @endif

                {{-- Busca e período: uma linha só de `lg` para cima, e a dos demais campos fica logo abaixo (a mesma altura com ou sem datas); em `2xl` cabe tudo numa linha. Abaixo de `lg` os campos são soltos na coluna. --}}
                <div wire:key="history-search" class="max-lg:contents lg:flex lg:basis-full lg:flex-wrap lg:items-end lg:gap-2 2xl:contents">
                <div class="min-w-0 basis-full lg:w-80 lg:basis-auto 2xl:w-auto 2xl:max-w-sm 2xl:min-w-40 2xl:flex-1">
                    <flux:input class="min-w-0" icon="magnifying-glass" aria-label="Buscar no histórico" placeholder="Contato, protocolo ou texto" wire:model.live.debounce.400ms="q" clearable />
                </div>

                <div class="min-w-0 basis-full lg:w-36 lg:basis-auto">
                    <flux:select size="sm" wire:model.live="period" label="Período" class="pe-7!">
                        <flux:select.option value="hoje">Hoje</flux:select.option>
                        <flux:select.option value="7">7 dias</flux:select.option>
                        <flux:select.option value="30">30 dias</flux:select.option>
                        <flux:select.option value="custom">Personalizado</flux:select.option>
                    </flux:select>
                </div>
                </div>

                <details wire:ignore.self class="filters-more group basis-full">
                    <summary class="flex min-h-9 cursor-pointer list-none items-center gap-1.5 text-sm font-medium text-ink-2 hover:text-ink [&::-webkit-details-marker]:hidden [@media(hover:none)]:min-h-11">
                        <flux:icon.chevron-right class="size-4 transition-transform group-open:rotate-90" aria-hidden="true" />
                        Mais filtros{{ $moreFilters > 0 ? " ({$moreFilters})" : '' }}
                    </summary>

                    <div class="grid grid-cols-2 items-end gap-2 pt-2 lg:contents">
                        @if ($period === 'custom')
                            <div class="min-w-0 lg:w-36"><flux:input type="date" size="sm" label="De" wire:model.live="from" /></div>
                            <div class="min-w-0 lg:w-36"><flux:input type="date" size="sm" label="Até" wire:model.live="to" /></div>
                        @endif

                        <div class="min-w-0 lg:w-38">
                            <flux:select size="sm" wire:model.live="sectorId" label="Setor">
                                <flux:select.option value="">Todos</flux:select.option>
                                @foreach ($sectors as $sector)
                                    <flux:select.option :value="$sector->id">{{ $sector->name }}{{ $sector->trashed() ? ' (apagado)' : '' }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>

                        @if ($agents !== null)
                            <div class="min-w-0 lg:w-38">
                                <flux:select size="sm" wire:model.live="userId" label="Atendente">
                                    <flux:select.option value="">Todos</flux:select.option>
                                    @foreach ($agents as $agent)
                                        <flux:select.option :value="$agent->id">{{ $agent->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </div>
                        @endif

                        <div class="min-w-0 lg:w-38 {{ $agents === null ? 'col-span-2' : '' }}">
                            <flux:select size="sm" wire:model.live="outcome" label="Motivo">
                                <flux:select.option value="">Todos</flux:select.option>
                                @foreach ($outcomes as $item)
                                    <flux:select.option :value="$item->id">{{ $item->name }}{{ $item->active ? '' : ' (desativado)' }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                    </div>
                </details>

                @if ($activeFilters > 0)
                    <flux:button size="sm" variant="subtle" icon="x-mark" wire:click="clearFilters">Limpar filtros</flux:button>
                @endif
            </div>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto">
            <x-loading-region target="q,period,from,to,sectorId,userId,outcome,$refresh,clearFilters,page,gotoPage,nextPage,previousPage" busy="select" class="min-h-[22rem] lg:m-4">
            <x-slot:skeleton><x-skeleton-rows shape="table" :rows="14" class="lg:rounded-xl lg:border lg:border-line lg:bg-surface" /></x-slot:skeleton>

            {{-- A tabela responde à largura do contêiner (`@container`), não à da tela: com a barra lateral aberta ou o painel da conversa ao lado, o Motivo sai abaixo de 68rem e depois a Duração abaixo de 54rem (a duração segue no painel), para o Contato ficar legível (mínimo de 12rem). Padrão `.table-cards` (docs/ui-botoes.md): abaixo de `lg` cada linha é um card. Células com `lg:px-4!`: o Flux zera o padding da primeira e da última coluna, e aqui a tabela fica dentro do cartão. --}}
            <div class="@container p-3 lg:overflow-hidden lg:rounded-xl lg:border lg:border-line lg:bg-surface lg:p-0">
                {{-- Sem tickets não há tabela: um <td> dentro do card do .table-cards sai deslocado. --}}
                @if ($tickets->isEmpty())
                    <x-empty-state icon="archive-box" title="Nenhum ticket encerrado com esses filtros." description="Ajuste o período ou os filtros." />
                @else
                    <flux:table data-testid="history-table" role="table" class="table-cards w-full">
                        {{-- <thead> à mão: o flux:table.columns não repassa atributos ao <tr>, e o `role="row"` precisa estar nele. --}}
                        <thead role="rowgroup" class="bg-canvas" data-flux-columns>
                            <tr role="row">
                                <flux:table.column role="columnheader" class="lg:min-w-48 lg:px-4! border-line!"><span class="text-xs font-semibold text-ink-3">Contato</span></flux:table.column>
                                <flux:table.column role="columnheader" class="w-28 lg:px-4! border-line!"><span class="text-xs font-semibold text-ink-3">Protocolo</span></flux:table.column>
                                <flux:table.column role="columnheader" class="w-36 lg:px-4! border-line!"><span class="text-xs font-semibold text-ink-3">Setor</span></flux:table.column>
                                <flux:table.column role="columnheader" class="w-36 lg:px-4! border-line!"><span class="text-xs font-semibold text-ink-3">Atendente</span></flux:table.column>
                                <flux:table.column role="columnheader" class="w-56 @max-[68rem]:lg:hidden lg:px-4! border-line!"><span class="text-xs font-semibold text-ink-3">Motivo</span></flux:table.column>
                                <flux:table.column role="columnheader" class="w-24 @max-[54rem]:lg:hidden lg:px-4! border-line!"><span class="text-xs font-semibold text-ink-3">Duração</span></flux:table.column>
                                <flux:table.column role="columnheader" class="w-36 lg:px-4! border-line!"><span class="text-xs font-semibold text-ink-3">Encerrado em</span></flux:table.column>
                            </tr>
                        </thead>
                        <flux:table.rows role="rowgroup">
                            @foreach ($tickets as $item)
                                <flux:table.row wire:key="history-{{ $item->id }}" role="row" class="relative has-data-loading:pointer-events-none has-data-loading:opacity-60 hover:bg-muted {{ $ticketId === $item->id ? 'bg-muted' : '' }}">
                                    <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!">
                                        {{-- Área de clique esticada: o ::after cobre a linha toda, então qualquer ponto dela abre a conversa. --}}
                                        <button type="button" wire:click="select({{ $item->id }})" class="flex min-h-9 w-full min-w-0 items-center gap-3 text-start after:absolute after:inset-0 [@media(hover:none)]:min-h-11">
                                            <x-avatar :src="$item->contact->avatarUrl()" :name="$item->contact->label()" shape="round" size="sm" decorative />
                                            <span class="min-w-0 flex-1 truncate text-sm font-medium text-ink" title="{{ $item->contact->label() }}">{{ $item->contact->label() }}</span>
                                        </button>
                                        <x-contact-chips :contact="$item->contact" testid="history-chip" class="mt-0.5" />
                                    </flux:table.cell>
                                    <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="table-cards-label" aria-hidden="true">Protocolo</span><span class="font-mono text-xs tabular-nums text-ink-2">{{ $item->protocol }}</span></flux:table.cell>
                                    <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="table-cards-label" aria-hidden="true">Setor</span><span class="text-xs text-ink-2">{{ $item->sector?->name ?? 'Sem setor' }}</span></flux:table.cell>
                                    <flux:table.cell role="cell" :data-empty="$item->assignee ? null : true" class="lg:px-4! lg:py-[11px] border-line!"><span class="table-cards-label" aria-hidden="true">Atendente</span><span class="text-xs text-ink-2">{{ $item->assignee?->name ?? '—' }}</span></flux:table.cell>
                                    <flux:table.cell role="cell" :data-empty="$item->closeReason || $item->closed_reason ? null : true" class="@max-[68rem]:lg:hidden lg:px-4! lg:py-[11px] border-line!">
                                        @if ($item->closeReason)
                                            <x-status-badge tone="neutral">{{ $item->closeReason->name }}</x-status-badge>
                                        @elseif ($item->closed_reason)
                                            <x-status-badge tone="neutral">{{ $item->closed_reason->label() }}</x-status-badge>
                                        @else
                                            <span class="text-xs text-ink-3">—</span>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell role="cell" class="@max-[54rem]:lg:hidden lg:px-4! lg:py-[11px] border-line!"><span class="table-cards-label" aria-hidden="true">Duração</span><span class="tabular-nums text-xs text-ink-2">{{ \App\Support\WaitLabel::duration($item->opened_at, $item->closed_at) }}</span></flux:table.cell>
                                    <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="tabular-nums text-xs text-ink-3">{{ $item->closed_at?->timezone($tz)->format('d/m/Y H:i') }}</span></flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                @endif
                @if ($tickets->hasPages())
                    <div class="py-3 lg:border-t lg:border-line lg:px-4">{{ $tickets->links() }}</div>
                @endif
            </div>
            </x-loading-region>
        </div>
    </section>

    {{-- Conversa. De `lg` para cima é um painel de 640 px por cima da tabela (véu clicável, foco preso, Esc fecha, o voltar do navegador também: resources/js/ticket-details.js); `contain: layout` faz dele o bloco da folha de detalhes. Abaixo de `lg` o invólucro some (`contents`) e a conversa é a tela cheia da Fase 3. --}}
    @if ($ticket)
    <div class="max-lg:contents history-panel lg:fixed lg:inset-y-0 lg:end-0 lg:z-40 lg:flex lg:w-[640px] lg:max-w-full lg:flex-col lg:border-s lg:border-line lg:bg-surface lg:[contain:layout]" x-trap.inert="panelTrapped" x-on:keydown.escape="closePanel($event)" x-bind:role="panelRole" x-bind:aria-modal="panelModalAttr" x-bind:aria-labelledby="panelLabel">
    <section class="@container flex min-h-0 flex-1 flex-col bg-canvas">
        {{-- Abaixo de `lg`: uma barra (Voltar, avatar, nome, Detalhes só com o ícone) e a linha do protocolo; as etiquetas ficam nos detalhes. --}}
        <header class="flex items-center gap-2 border-b border-line bg-surface px-3 py-1.5 lg:gap-3 lg:px-4 lg:py-3">
            <flux:button variant="subtle" size="sm" icon="arrow-left" class="lg:hidden" wire:click="$set('ticketId', null)" aria-label="Voltar para a lista" />
            <x-avatar :src="$ticket->contact->avatarUrl()" :name="$ticket->contact->label()" shape="round" size="lg" decorative />

            <div class="min-w-0 flex-1">
                <p id="history-panel-title" data-testid="header-title" class="truncate text-base font-semibold text-ink">{{ $ticket->contact->label() }}</p>
                <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
                    <x-conversation-header-line :ticket="$ticket" :tz="$tz" :show-channel="$showChannel" />
                </div>
                <x-contact-chips :contact="$ticket->contact" testid="history-panel-chip" class="mt-0.5 max-lg:hidden" />
            </div>

            <flux:button size="sm" variant="subtle" icon="information-circle" class="lg:hidden" x-on:click="sheet = true" aria-controls="ticket-details" aria-label="Detalhes" title="Detalhes" />
            <flux:button size="sm" variant="subtle" icon="information-circle" class="max-lg:hidden" x-on:click="sheet = true" aria-controls="ticket-details">Detalhes</flux:button>
            <flux:button size="sm" variant="subtle" icon="x-mark" class="max-lg:hidden" autofocus wire:click="$set('ticketId', null)" aria-label="Fechar" title="Fechar" />
        </header>

        <div class="border-b border-line bg-surface-2 px-4 py-2 text-xs text-ink-2" role="status">
            {{-- Cada parte é inteira (`flex-wrap`); o "·" fica pendurado à esquerda da duração e é cortado quando ela desce para a segunda linha (`overflow-x-clip`). --}}
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 overflow-x-clip">
                <span>Encerrado em {{ $ticket->closed_at?->timezone($tz)->format('d/m/Y \à\s H:i') }}@if ($closer) por {{ $closer }}@endif</span>
                <span class="relative whitespace-nowrap before:absolute before:end-[calc(100%+0.3125rem)] before:content-['·']">duração {{ \App\Support\WaitLabel::duration($ticket->opened_at, $ticket->closed_at) }}</span>
                @if ($ticket->closeReason)
                    <x-status-badge tone="neutral">{{ $ticket->closeReason->name }}</x-status-badge>
                @elseif ($ticket->closed_reason)
                    <x-status-badge tone="neutral">{{ $ticket->closed_reason->label() }}</x-status-badge>
                @endif
            </div>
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
    </section>

    {{-- Detalhes --}}
        <x-ticket-details :ticket="$ticket" :tz="$tz" :readonly="true" :events="$events" :timeline="$timeline" panel />
    </div>

    {{-- Véu atrás do painel: o clique fora o fecha. --}}
    <div class="fixed inset-0 z-30 bg-black/40 max-lg:hidden" aria-hidden="true" wire:click="$set('ticketId', null)"></div>
    @endif

    {{-- A janela do "Conversar" do painel de detalhes (a raiz dela sai do fluxo da grade). --}}
    <livewire:inbox.new-conversation defer :key="'new-conversation'" />
</div>
