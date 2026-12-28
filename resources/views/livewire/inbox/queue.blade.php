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
        @php
            $closedTab = $tab === 'encerrados';
            $oldest = $urgency['oldestSince'];
        @endphp
        {{-- Linha 1: título, urgência em texto (só com alguém esperando) e as ações. O leitor de tela é avisado só quando "fora do SLA" muda; o resto (`aria-live="off"`, a espera sobe sozinha) não é anunciado. --}}
        <div class="queue-head-row flex items-center justify-between gap-2">
            <div class="urg-row flex min-w-0 flex-1 items-center gap-x-3">
                {{-- Abaixo de `lg` o título "Fila" já está na barra superior: aqui fica só para o leitor de tela. --}}
                <h1 class="text-base font-semibold text-ink max-lg:sr-only">Fila</h1>
                @if ($urgency['waiting'] > 0)
                    @php
                        $overdueText = $urgency['overdue'].' fora do SLA';
                        $waitingText = $urgency['waiting'].' esperando resposta';
                    @endphp
                    <p class="urg" role="status" aria-label="Resumo de urgência" data-testid="queue-urgency">
                        @if ($urgency['overdue'] > 0)
                            <button type="button" class="urg-overdue" wire:click="showOverdue" title="{{ $overdueText }}" data-testid="queue-urgency-overdue"><flux:icon.exclamation-triangle variant="micro" aria-hidden="true" /><span aria-hidden="true">{{ $urgency['overdue'] }}</span><span class="sr-only">{{ $overdueText }}</span></button>
                        @else
                            <span class="urg-ok" title="{{ $overdueText }}"><flux:icon.check variant="micro" aria-hidden="true" /><span aria-hidden="true">0</span><span class="sr-only">{{ $overdueText }}</span></span>
                        @endif
                        <span class="urg-item" aria-live="off" title="{{ $waitingText }}"><flux:icon.inbox variant="micro" aria-hidden="true" /><span aria-hidden="true">{{ $urgency['waiting'] }}</span><span class="sr-only">{{ $waitingText }}</span></span>
                        @if ($oldest !== null)
                            <span class="urg-item" aria-live="off" title="Espera mais antiga" wire:key="urg-oldest-{{ $oldest->timestamp }}" x-data="relativeTime('{{ $oldest->toIso8601String() }}')"><flux:icon.clock variant="micro" aria-hidden="true" /><span aria-hidden="true" x-text="label">{{ \App\Support\WaitLabel::narrow($oldest, now()) }}</span><span class="sr-only">espera mais antiga <span x-text="label">{{ \App\Support\WaitLabel::narrow($oldest, now()) }}</span></span></span>
                        @endif
                    </p>
                @endif
            </div>
            <div class="flex shrink-0 items-center gap-1">
                <livewire:account.queue-density />
                <flux:button size="sm" variant="primary" icon="plus" class="max-lg:hidden" aria-label="Nova conversa" tooltip="Nova conversa" x-on:click="$dispatch('start-conversation')" />
            </div>
        </div>

        {{-- Linha 2: busca, filtro de etiqueta (só existe com etiquetas cadastradas, vale ao escolher), botão "Na automação" (só em Todos e Aguardando, e só com alguém lá) e ordem. A busca (sem texto dentro; o nome acessível diz o que ela procura) só estreita o que a pessoa já vê (nome, telefone ou protocolo); Esc dentro do campo limpa o termo. A ordem alterna entre os dois modos; em Encerrados (sempre pelo encerramento mais recente) e com o botão da Automação ligado (sempre do mais recente) fica desabilitada, com o motivo no nome acessível. --}}
        @php
            $tags = $contactTags->concat($ticketTags);
            $activeTag = $tagId === null ? null : $tags->firstWhere('id', $tagId);
            $urgent = $sort !== 'recente' && ! $botOn;
            $sortLabel = 'Ordem: '.($urgent ? 'mais urgente' : 'mais recente');
            $sortLocked = $closedTab || $botOn;
            $sortHint = $closedTab ? 'Encerrados ficam pela data de encerramento' : ($botOn ? 'Na automação fica do mais recente' : 'Trocar para '.($urgent ? 'mais recente' : 'mais urgente'));
            $botCount = $tabCounts['automacao'];
            $botLabel = 'Mostrar só os '.$botCount.' na Automação';
        @endphp
        <div class="queue-head-row mt-2 flex items-center gap-2 lg:mt-3">
            <div class="min-w-0 flex-1" x-data="queueSearch" x-on:keydown.escape="escape">
                <flux:input data-testid="queue-search-field" size="sm" icon="magnifying-glass" wire:model.live.debounce.300ms="search" aria-label="Buscar por nome, telefone ou protocolo" autocomplete="off" maxlength="100" />
            </div>

            @if ($tags->isNotEmpty())
                <x-popover id="queue-tag-filter" label="Filtrar por etiqueta" class="shrink-0" width="w-72">
                    <x-slot:trigger>
                        <flux:button size="sm" :variant="$tagId === null ? 'subtle' : 'filled'" icon="funnel" aria-label="Filtrar por etiqueta" title="Filtrar por etiqueta" data-popover-trigger x-on:click="toggle" x-bind:aria-expanded="open" aria-controls="queue-tag-filter" />
                    </x-slot:trigger>

                    <x-tag-picker :tags="$tags" grouped label="Filtrar por etiqueta" model="tagId" :selected="$tagId" placeholder="Todas as etiquetas" />
                </x-popover>
            @endif

            @if ($botCount > 0 && in_array($tab, ['todos', 'aguardando'], true))
                <flux:button size="sm" :variant="$botOn ? 'filled' : 'subtle'" class="shrink-0 tabular-nums" icon="cpu-chip" :aria-label="$botLabel" :title="$botLabel" :aria-pressed="$botOn ? 'true' : 'false'" wire:click="$toggle('bot')" data-testid="queue-bot-filter"><span aria-hidden="true">Automação</span> {{ $botCount }}</flux:button>
            @endif

            <flux:button size="sm" variant="subtle" class="shrink-0" :icon="$urgent ? 'fire' : 'clock'" :aria-label="$sortLocked ? $sortLabel.'. '.$sortHint : $sortLabel" :title="$sortHint" :disabled="$sortLocked" wire:click="setQueueSort('{{ $urgent ? 'recente' : 'urgente' }}')" data-testid="queue-sort" />
        </div>

        @if ($activeTag !== null)
            <flux:button size="xs" variant="filled" icon="x-mark" class="queue-head-row mt-2 max-w-full" wire:click="$set('tagId', null)" aria-label="Remover filtro: {{ $activeTag->name }}"><span class="truncate">{{ $activeTag->name }}</span></flux:button>
        @endif

        <div class="mt-2 lg:mt-3">
            <flux:radio.group wire:model.live="tab" variant="segmented" size="sm" aria-label="Visão da fila" data-test="queue-tabs" x-data="tabIndicator">
                <span data-tab-indicator aria-hidden="true" hidden wire:ignore></span>
                <flux:radio value="todos" data-testid="tab-todos" class="min-w-fit! flex-auto! gap-1! px-1! text-xs!">Todos</flux:radio>
                <flux:radio value="aguardando" data-testid="tab-aguardando" class="min-w-fit! flex-auto! gap-1! px-1! text-xs!">Aguardando @if (! empty($tabCounts['aguardando']))<span data-testid="tab-count-aguardando" class="tabular-nums text-ink-2">{{ $tabCounts['aguardando'] }}</span>@endif</flux:radio>
                <flux:radio value="meus" data-testid="tab-meus" class="min-w-fit! flex-auto! gap-1! px-1! text-xs!">Meus @if (! empty($tabCounts['meus']))<span data-testid="tab-count-meus" class="tabular-nums text-ink-2">{{ $tabCounts['meus'] }}</span>@endif</flux:radio>
                <flux:radio value="encerrados" data-testid="tab-encerrados" class="min-w-fit! flex-auto! gap-1! px-1! text-xs!">Encerrados</flux:radio>
            </flux:radio.group>
        </div>
    </header>

    {{-- Abaixo de `lg` o "Nova conversa" do cabeçalho some (`hidden`: o leitor de tela vê um só) e este botão flutua acima da barra inferior; a lista reserva o espaço do fim para ele não cobrir o último card, e ele sai do caminho enquanto se rola para baixo (queue-scroll.js). --}}
    <flux:button size="sm" variant="primary" icon="plus" class="queue-fab lg:hidden" aria-label="Nova conversa" x-on:click="$dispatch('start-conversation')" />

    {{-- A lista de antes esmaece (depois de 100 ms, sem piscar em resposta rápida) enquanto a aba, a busca ou um filtro carrega; o leitor de tela é avisado pelo role="status" irmão da lista (fora do aria-busy). O wire:target nomeia as ações: sem ele a lista esmaeceria a cada evento do websocket. --}}
    <p role="status" class="sr-only"><span wire:loading.delay.shorter wire:target="tab,tagId,search,bot,setQueueSort,clearFilters,showOverdue">Atualizando a lista…</span></p>
    <div class="queue-list relative min-h-0 flex-1 overflow-y-auto" x-data="queueScroll" x-on:scroll.passive="onScroll()" wire:loading.delay.shorter.class="opacity-60" wire:loading.delay.shorter.attr="aria-busy" wire:target="tab,tagId,search,bot,setQueueSort,clearFilters,showOverdue">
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
                        <x-slot:action><flux:button size="sm" variant="filled" wire:click="clearFilters">Limpar filtro</flux:button></x-slot:action>
                    </x-empty-state>
                @else
                    <x-empty-state compact icon="archive-box" title="Nenhum ticket encerrado nos últimos 7 dias." />
                @endif
            @endif

            <p class="p-4 text-center text-xs"><a href="{{ route('historico') }}" wire:navigate class="text-accent-content underline">Busca completa</a></p>
        @else
        {{-- Lista plana: o divisor só aparece em "Mais urgente" e só se alguém espera resposta. --}}
        @foreach ($list as $item)
            @if ($item->id === $dividerBefore)
                <h2 class="px-4 pt-4 pb-2 text-xs font-bold tracking-wider text-ink-2 uppercase" data-testid="queue-divider">Já respondidos · aguardam o cliente</h2>
            @endif

            @include('livewire.inbox.queue-card')
        @endforeach

        @if ($list->isEmpty())
            @if ($searching || $tagId !== null || $botOn)
                <x-empty-state compact icon="magnifying-glass" title="Nada por aqui" :description="$searching ? 'Nada encontrado para «'.trim($search).'».' : 'Nenhum ticket com este filtro.'">
                    <x-slot:action><flux:button size="sm" variant="filled" wire:click="clearFilters">Limpar filtro</flux:button></x-slot:action>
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
