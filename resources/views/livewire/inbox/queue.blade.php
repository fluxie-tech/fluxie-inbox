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
    <header class="border-b border-line p-4" x-data="queueSearch" data-open="{{ $search !== '' ? '1' : '0' }}" x-on:keydown.escape="escape">
        <div class="flex items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-3">
                <h1 class="text-base font-semibold text-ink">Fila</h1>
                <livewire:account.queue-density />
            </div>
            <div class="flex items-center gap-1">
                <flux:button size="sm" variant="subtle" icon="magnifying-glass" aria-label="Buscar na fila" tooltip="Buscar na fila" x-on:click="toggle" x-bind:aria-expanded="open" />
                <flux:button size="sm" variant="primary" icon="pencil-square" aria-label="Nova conversa" tooltip="Nova conversa" x-on:click="$dispatch('start-conversation')" />
            </div>
        </div>

        {{-- Resumo de urgência: só aparece com alguém esperando. O leitor de tela é avisado só quando "fora do SLA" muda; as outras duas colunas (`aria-live="off"`, a espera sobe sozinha) não são anunciadas. --}}
        @if ($urgency['waiting'] > 0)
            @php
                $oldest = $urgency['oldestSince'];
            @endphp
            <div class="urg mt-3" role="status" aria-label="Resumo de urgência" data-testid="queue-urgency">
                <div class="urg-cell" aria-live="off">
                    <span class="urg-value">{{ $urgency['waiting'] }}</span>
                    <span class="urg-caption">esperando resposta</span>
                </div>
                @if ($urgency['overdue'] > 0)
                    <button type="button" class="urg-cell urg-cell--danger" wire:click="showOverdue" data-testid="queue-urgency-overdue">
                        <span class="urg-value"><flux:icon.exclamation-triangle variant="micro" aria-hidden="true" />{{ $urgency['overdue'] }}</span>
                        <span class="urg-caption">fora do SLA</span>
                    </button>
                @else
                    <div class="urg-cell urg-cell--ok">
                        <span class="urg-value"><flux:icon.check variant="micro" aria-hidden="true" />0</span>
                        <span class="urg-caption">fora do SLA</span>
                    </div>
                @endif
                <div class="urg-cell" aria-live="off">
                    @if ($oldest !== null)
                        <span class="urg-value" wire:key="urg-oldest-{{ $oldest->timestamp }}" x-data="relativeTime('{{ $oldest->toIso8601String() }}')" x-text="label">{{ \App\Support\WaitLabel::narrow($oldest, now()) }}</span>
                    @endif
                    <span class="urg-caption">espera mais antiga</span>
                </div>
            </div>
        @endif

        {{-- Ordem sempre à vista; em Encerrados (sempre pelo encerramento mais recente) fica desabilitada, com o motivo escrito. --}}
        @php
            $closedTab = $tab === 'encerrados';
        @endphp
        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1">
            <flux:radio.group wire:model.live="sort" variant="segmented" size="sm" aria-label="Ordem da fila" class="w-fit" :disabled="$closedTab">
                <flux:radio value="urgente" icon="fire" icon:variant="micro" :disabled="$closedTab" class="px-2.5! text-xs!">Mais urgente</flux:radio>
                <flux:radio value="recente" icon="clock" icon:variant="micro" :disabled="$closedTab" class="px-2.5! text-xs!">Mais recente</flux:radio>
            </flux:radio.group>
            @if ($closedTab)
                <p class="text-xs text-ink-2">Encerrados ficam pela data de encerramento</p>
            @endif
        </div>

        {{-- A busca só estreita o que o usuário já vê (nome, telefone ou protocolo); fechar o campo a limpa. --}}
        <div x-show="open" x-cloak class="mt-3">
            <flux:input x-ref="field" data-testid="queue-search-field" size="sm" icon="magnifying-glass" wire:model.live.debounce.300ms="search" placeholder="Nome, telefone ou protocolo" aria-label="Buscar na fila" autocomplete="off" maxlength="100" />
        </div>

        {{-- Três visões do dia a dia sempre à mão; a rara (histórico recente) fica no menu "Mais". --}}
        @php
            $more = ['encerrados' => 'Encerrados'];
            $moreActive = array_key_exists($tab, $more);
        @endphp
        <div class="mt-3 flex items-center gap-2">
            <flux:radio.group wire:model.live="tab" variant="segmented" size="sm" class="min-w-0 flex-1" aria-label="Visão da fila">
                <flux:radio value="todos" data-testid="tab-todos" class="min-w-fit! flex-auto! gap-1! overflow-hidden! px-1! text-xs!">Todos</flux:radio>
                <flux:radio value="aguardando" data-testid="tab-aguardando" class="min-w-fit! flex-auto! gap-1! overflow-hidden! px-1! text-xs!">Aguardando @if (! empty($tabCounts['aguardando']))<span data-testid="tab-count-aguardando" class="tabular-nums text-ink-2">{{ $tabCounts['aguardando'] }}</span>@endif</flux:radio>
                <flux:radio value="meus" data-testid="tab-meus" class="min-w-fit! flex-auto! gap-1! overflow-hidden! px-1! text-xs!">Meus @if (! empty($tabCounts['meus']))<span data-testid="tab-count-meus" class="tabular-nums text-ink-2">{{ $tabCounts['meus'] }}</span>@endif</flux:radio>
            </flux:radio.group>

            <flux:dropdown position="bottom" align="end">
                <flux:button size="sm" :variant="$moreActive ? 'filled' : 'subtle'" :icon-trailing="$moreActive ? null : 'chevron-down'" class="shrink-0 px-2! text-xs!" data-testid="tab-more" aria-label="{{ $moreActive ? $more[$tab].' (mais visões da fila)' : 'Mais visões da fila' }}">
                    {{ $moreActive ? $more[$tab] : 'Mais' }}
                </flux:button>

                <flux:menu>
                    @foreach ($more as $key => $label)
                        <flux:menu.item wire:click="$set('tab', '{{ $key }}')" :icon="$tab === $key ? 'check' : null" :suffix="empty($tabCounts[$key]) ? null : (string) $tabCounts[$key]" data-testid="tab-{{ $key }}">{{ $label }}</flux:menu.item>
                    @endforeach
                </flux:menu>
            </flux:dropdown>
        </div>

        @if ($contactTags->isNotEmpty() || $ticketTags->isNotEmpty())
            <div class="mt-3">
                <x-tag-picker :tags="$contactTags->concat($ticketTags)" grouped label="Filtrar por etiqueta" model="tagId" :selected="$tagId" placeholder="Todas as etiquetas" />
            </div>
        @endif
    </header>

    <div class="vt-queue-list relative min-h-0 flex-1 overflow-y-auto">
        @php
            $searching = trim($search) !== '';
        @endphp
        @if ($tab === 'encerrados')
            @foreach ($closed as $item)
                @include('livewire.inbox.queue-card', ['closedCard' => true])
            @endforeach

            @if ($closed->isEmpty())
                @if ($searching)
                    <x-empty-state compact icon="magnifying-glass" :title="'Nada encontrado para «'.trim($search).'».'" />
                @else
                    <x-empty-state compact icon="archive-box" title="Nenhum ticket encerrado nos últimos 7 dias." />
                @endif
            @endif

            <p class="p-4 text-center text-xs"><a href="{{ route('historico') }}" wire:navigate class="text-accent-content underline">Busca completa</a></p>
        @else
        {{-- No topo de Todos e Aguardando, recolhido: a triagem do bot não disputa lugar com quem espera gente. --}}
        @if ($pending->isNotEmpty())
            <x-disclosure :open="$botGroupOpen" testid="queue-bot-section" :title="'Na automação · '.$pending->count()" class="[&>summary]:px-4">
                @foreach ($pending as $item)
                    @include('livewire.inbox.queue-card')
                @endforeach
            </x-disclosure>
        @endif

        {{-- Lista plana: o divisor só aparece em "Mais urgente" e só se alguém espera resposta. --}}
        @foreach ($list as $item)
            @if ($item->id === $dividerBefore)
                <h2 class="px-4 pt-4 pb-2 text-xs font-bold tracking-wider text-ink-2 uppercase" data-testid="queue-divider">Já respondidos · aguardam o cliente</h2>
            @endif

            @include('livewire.inbox.queue-card')
        @endforeach

        @if ($pending->isEmpty() && $list->isEmpty())
            @if ($searching)
                <x-empty-state compact icon="magnifying-glass" :title="'Nada encontrado para «'.trim($search).'».'" />
            @else
                <x-empty-state compact icon="inbox" title="Nenhum ticket por aqui." />
            @endif
        @endif
        @endif
    </div>
</section>
