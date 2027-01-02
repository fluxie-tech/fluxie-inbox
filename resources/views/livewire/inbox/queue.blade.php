{{-- Raiz da Fila: o atributo `data-hide-below-lg` só vai no render da página (o morph o copiaria de volta depois do "Voltar"); o navegador esconde a lista (abaixo de `lg`) quando há conversa aberta e avisa o servidor de qual é (resources/js/ticket-details.js). --}}
<section
    class="flex min-h-0 flex-col border-e border-line"
    x-data="queuePresence"
    x-bind:class="hiddenWhenOpen"
    x-effect="syncOpenTicket()"
    @if ($openTicketId !== null && ! \Livewire\Livewire::isLivewireRequest()) data-hide-below-lg @endif
    data-client-presence="{{ json_encode($clientPresence, JSON_THROW_ON_ERROR) }}"
    data-presence-ttl="{{ config('presence.state_ttl_seconds') }}"
>
    <div class="hidden" x-data="queueEvents"></div>
    <header class="border-b border-line p-3 lg:p-4">
        {{-- Linha 1: título e "Nova conversa" com nome. Abaixo de `lg` o título já está na barra superior e o botão flutua (`queue-fab`): aqui fica só o título para o leitor de tela. --}}
        <div class="flex items-center justify-between gap-2">
            <h1 class="text-base font-semibold text-ink max-lg:sr-only">Fila</h1>
            <flux:button size="sm" variant="primary" icon="plus" class="shrink-0 max-lg:hidden" x-on:click="$dispatch('start-conversation')">Nova conversa</flux:button>
        </div>

        {{-- Aviso de atrasadas: só existe com alguma. A conta é a do menu (`urgency`), e o tempo é o da que espera há mais tempo entre elas. --}}
        @php
            $overdue = $urgency['overdue'];
            $oldest = $urgency['oldest']?->waiting_since;
            $overdueText = $overdue === 0 ? '' : $overdue.($overdue === 1 ? ' atrasada' : ' atrasadas');
        @endphp
        {{-- Região permanente só com a contagem: o leitor de tela é avisado quando ela muda, e não a cada minuto da espera. --}}
        <p role="status" class="sr-only" data-testid="queue-overdue-status">{{ $overdue === 0 ? '' : $overdue.($overdue === 1 ? ' conversa atrasada' : ' conversas atrasadas') }}</p>
        @if ($overdue > 0)
            <div class="queue-head-row queue-overdue lg:mt-3" data-testid="queue-overdue">
                <p class="flex min-w-0 items-center gap-1.5">
                    <flux:icon.exclamation-triangle variant="micro" class="size-4 shrink-0" aria-hidden="true" />
                    <span wire:key="overdue-since-{{ $oldest->timestamp }}" x-data="relativeTime('{{ $oldest->toIso8601String() }}')">{{ $overdueText }} · há <span x-text="label">{{ \App\Support\WaitLabel::narrow($oldest, now()) }}</span></span>
                </p>
                <button type="button" class="queue-overdue-open" wire:click="showOverdue" aria-label="Ver a conversa atrasada há mais tempo" data-testid="queue-overdue-open">Ver</button>
            </div>
        @endif

        {{-- Linha 2: busca e "Filtros". A busca só estreita o que a pessoa já vê (nome, telefone ou protocolo); Esc dentro do campo limpa o termo. --}}
        @php
            $closedTab = $tab === 'encerrados';
            $tags = $contactTags->concat($ticketTags);
            // Em Encerradas a etiqueta não filtra: ela não conta nem aparece como filtro ativo.
            $activeTag = $tagId === null || $closedTab ? null : $tags->firstWhere('id', $tagId);
            $activeFilters = ($activeTag === null ? 0 : 1) + ($botOn ? 1 : 0);
            $urgent = $sort !== 'recente' && ! $botOn && ! $closedTab;
            $sortLocked = $closedTab || $botOn;
            $botCount = $tabCounts['automacao'];
        @endphp
        <div class="queue-head-row mt-2 flex items-center gap-2 first:mt-0 lg:mt-3">
            <div class="min-w-0 flex-1" x-data="queueSearch" x-on:keydown.escape="escape">
                <flux:input data-testid="queue-search-field" size="sm" icon="magnifying-glass" wire:model.live.debounce.300ms="search" placeholder="Buscar cliente" aria-label="Buscar cliente por nome, telefone ou protocolo" autocomplete="off" maxlength="100" />
            </div>

            <x-popover id="queue-filters" label="Filtros da Fila" class="shrink-0" width="w-72">
                <x-slot:trigger>
                    <flux:button size="sm" :variant="$activeFilters > 0 ? 'filled' : 'outline'" icon="funnel" data-popover-trigger x-on:click="toggle" x-bind:aria-expanded="open" aria-controls="queue-filters" data-testid="queue-filters">Filtros @if ($activeFilters > 0)<span class="tabular-nums" aria-hidden="true">({{ $activeFilters }})</span><span class="sr-only">, {{ $activeFilters === 1 ? '1 ativo' : $activeFilters.' ativos' }}</span>@endif</flux:button>
                </x-slot:trigger>

                {{-- O foco entra aqui, e não no seletor de etiqueta, que abriria a lista dele por cima das outras opções. --}}
                <div tabindex="-1" data-popover-focus class="space-y-4 outline-none">
                    @if ($tags->isNotEmpty() && ! $closedTab)
                        <div>
                            <p class="mb-1.5 text-xs font-medium text-ink-2" aria-hidden="true">Etiqueta</p>
                            <x-tag-picker :tags="$tags" grouped label="Filtrar por etiqueta" model="tagId" :selected="$tagId" placeholder="Todas as etiquetas" />
                        </div>
                    @endif

                    {{-- Só em Todas e Para assumir, e só com alguém lá. --}}
                    @if ($botCount > 0 && in_array($tab, ['todos', 'aguardando'], true))
                        <flux:button size="sm" :variant="$botOn ? 'filled' : 'outline'" class="w-full tabular-nums" :icon="$botOn ? 'check' : 'cpu-chip'" :aria-pressed="$botOn ? 'true' : 'false'" wire:click="$toggle('bot')" data-testid="queue-bot-filter">Só na automação ({{ $botCount }})</flux:button>
                    @endif

                    <div role="group" aria-labelledby="queue-sort-label" @if ($sortLocked) aria-describedby="queue-sort-hint" @endif data-testid="queue-sort">
                        <p id="queue-sort-label" class="mb-1.5 text-xs font-medium text-ink-2">Ordem</p>
                        <div class="grid grid-cols-2 gap-2">
                            <flux:button size="sm" :variant="$urgent ? 'filled' : 'outline'" :icon="$urgent ? 'check' : null" :aria-pressed="$urgent ? 'true' : 'false'" :disabled="$sortLocked" wire:click="setQueueSort('urgente')">Mais urgente</flux:button>
                            <flux:button size="sm" :variant="$urgent ? 'outline' : 'filled'" :icon="$urgent ? null : 'check'" :aria-pressed="$urgent ? 'false' : 'true'" :disabled="$sortLocked" wire:click="setQueueSort('recente')">Mais recente</flux:button>
                        </div>
                        @if ($sortLocked)
                            <p id="queue-sort-hint" class="mt-1.5 text-xs text-ink-3">{{ $closedTab ? 'Encerradas ficam pela data de encerramento' : 'Na automação fica do mais recente' }}</p>
                        @endif
                    </div>

                    <div>
                        <p class="mb-1.5 text-xs font-medium text-ink-2" aria-hidden="true">Tamanho da lista</p>
                        <livewire:account.queue-density variant="segmented" />
                    </div>
                </div>
            </x-popover>
        </div>

        {{-- Os filtros ligados ficam à vista fora do menu (também ao rolar no celular), cada um com o seu X. --}}
        @if ($activeFilters > 0)
            <div class="mt-2 flex flex-wrap items-center gap-2" role="group" aria-label="Filtros ativos" data-testid="queue-active-filters">
                @if ($activeTag !== null)
                    <flux:button size="xs" variant="filled" icon="x-mark" class="max-w-full" wire:click="$set('tagId', null)" aria-label="Remover filtro: {{ $activeTag->name }}"><span class="truncate">{{ $activeTag->name }}</span></flux:button>
                @endif
                @if ($botOn)
                    <flux:button size="xs" variant="filled" icon="x-mark" wire:click="$set('bot', false)" aria-label="Remover filtro: Na automação">Na automação</flux:button>
                @endif
                <flux:button size="xs" variant="subtle" wire:click="removeFilters" data-testid="queue-clear-filters">Limpar filtros</flux:button>
            </div>
        @endif

        <div class="mt-2 lg:mt-3">
            <flux:radio.group wire:model.live="tab" variant="segmented" size="sm" aria-label="Visão da fila" data-test="queue-tabs" x-data="tabIndicator">
                <span data-tab-indicator aria-hidden="true" hidden wire:ignore></span>
                <flux:radio value="todos" data-testid="tab-todos" class="min-w-fit! flex-auto! gap-1! px-1! text-xs!">Todas</flux:radio>
                <flux:radio value="aguardando" data-testid="tab-aguardando" class="min-w-fit! flex-auto! gap-1! px-1! text-xs!">Para assumir @if (! empty($tabCounts['aguardando']))<span data-testid="tab-count-aguardando" class="tabular-nums text-ink-2">{{ $tabCounts['aguardando'] }}</span>@endif</flux:radio>
                <flux:radio value="meus" data-testid="tab-meus" class="min-w-fit! flex-auto! gap-1! px-1! text-xs!">Minhas @if (! empty($tabCounts['meus']))<span data-testid="tab-count-meus" class="tabular-nums text-ink-2">{{ $tabCounts['meus'] }}</span><span class="sr-only">{{ $tabCounts['meus'] === 1 ? 'espera' : 'esperam' }} a sua resposta</span>@endif</flux:radio>
                <flux:radio value="encerrados" data-testid="tab-encerrados" class="min-w-fit! flex-auto! gap-1! px-1! text-xs!">Encerradas</flux:radio>
            </flux:radio.group>
        </div>
    </header>

    {{-- Abaixo de `lg` o "Nova conversa" do cabeçalho some (`hidden`: o leitor de tela vê um só) e este botão flutua acima da barra inferior; a lista reserva o espaço do fim para ele não cobrir o último card, e ele sai do caminho enquanto se rola para baixo (queue-scroll.js). --}}
    <flux:button size="sm" variant="primary" icon="plus" class="queue-fab lg:hidden" x-on:click="$dispatch('start-conversation')">Nova conversa</flux:button>

    {{-- A lista de antes esmaece (depois de 100 ms, sem piscar em resposta rápida) enquanto a aba, a busca ou um filtro carrega; o leitor de tela é avisado pelo role="status" irmão da lista (fora do aria-busy). O wire:target nomeia as ações: sem ele a lista esmaeceria a cada evento do websocket. --}}
    <p role="status" class="sr-only"><span wire:loading.delay.shorter wire:target="tab,tagId,search,bot,setQueueSort,clearFilters,removeFilters,showOverdue">Atualizando a lista…</span></p>
    <div class="queue-list relative min-h-0 flex-1 overflow-y-auto" x-data="queueScroll" x-on:scroll.passive="onScroll()" wire:loading.delay.shorter.class="opacity-60" wire:loading.delay.shorter.attr="aria-busy" wire:target="tab,tagId,search,bot,setQueueSort,clearFilters,removeFilters,showOverdue">
        @php
            $searching = trim($search) !== '';
        @endphp
        @if ($tab === 'encerrados')
            @foreach ($closed as $item)
                @include('livewire.inbox.queue-card', ['closedCard' => true])
            @endforeach

            @if ($closed->isEmpty())
                @if ($searching)
                    <x-empty-state compact icon="magnifying-glass" title="Nada por aqui" :description="'Nada encontrado para «'.trim($search).'».'">
                        <x-slot:action><flux:button size="sm" variant="filled" wire:click="clearFilters">Limpar busca e filtros</flux:button></x-slot:action>
                    </x-empty-state>
                @else
                    <x-empty-state compact icon="archive-box" title="Nenhuma conversa encerrada nos últimos 7 dias." />
                @endif
            @endif

            <p class="p-4 text-center text-xs"><a href="{{ route('historico') }}" wire:navigate class="text-accent-content underline">Busca completa</a></p>
        @else
        {{-- Lista plana: o divisor só aparece em "Mais urgente" e só se alguém espera resposta. --}}
        @foreach ($list as $item)
            @if ($item->id === $dividerBefore)
                <h2 class="px-4 pt-4 pb-2 text-xs font-bold tracking-wider text-ink-2 uppercase" data-testid="queue-divider">Já respondidas · aguardam o cliente</h2>
            @endif

            @include('livewire.inbox.queue-card')
        @endforeach

        @if ($list->isEmpty())
            @if ($searching || $tagId !== null || $botOn)
                <x-empty-state compact icon="magnifying-glass" title="Nada por aqui" :description="$searching ? 'Nada encontrado para «'.trim($search).'».' : 'Nenhuma conversa com este filtro.'">
                    <x-slot:action><flux:button size="sm" variant="filled" wire:click="clearFilters">Limpar busca e filtros</flux:button></x-slot:action>
                </x-empty-state>
            @else
                <x-empty-state compact icon="inbox" title="Ninguém esperando" />
            @endif
        @endif
        @endif

        {{-- Camada dos fantasmas dos cards que saem (resources/js/queue-flip.js): o Livewire não a toca e nada nela é lido, clicado ou focado. --}}
        <div wire:ignore x-ignore aria-hidden="true" data-queue-ghosts class="pointer-events-none absolute inset-x-0 top-0"></div>
    </div>
</section>
