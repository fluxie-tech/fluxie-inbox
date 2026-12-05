@php
    $tz = config('app.display_timezone');
@endphp

{{-- Raiz da Fila: o navegador esconde a lista (abaixo de `lg`) quando há conversa aberta e avisa o servidor de qual é (resources/js/ticket-details.js). --}}
<section
    class="flex min-h-0 flex-col border-e border-line"
    x-data="queuePresence"
    x-bind:class="hiddenWhenOpen"
    x-effect="syncOpenTicket()"
    @if ($openTicketId !== null) data-hide-below-lg @endif
    data-client-presence="{{ json_encode($clientPresence, JSON_THROW_ON_ERROR) }}"
    data-presence-ttl="{{ config('presence.state_ttl_seconds') }}"
>
    <header class="border-b border-line p-4" x-data="queueSearch" data-open="{{ $search !== '' ? '1' : '0' }}" x-on:keydown.escape="escape">
        <div class="flex items-center justify-between gap-2">
            <h1 class="text-base font-semibold text-ink">Fila</h1>
            <div class="flex items-center gap-1">
                <flux:button size="sm" variant="subtle" icon="magnifying-glass" aria-label="Buscar na fila" tooltip="Buscar na fila" x-on:click="toggle" x-bind:aria-expanded="open" />
                <flux:button size="sm" variant="primary" icon="plus" x-on:click="$dispatch('start-conversation')">Nova conversa</flux:button>
            </div>
        </div>

        {{-- A busca só estreita o que o usuário já vê (nome, telefone ou protocolo); fechar o campo a limpa. --}}
        <div x-show="open" x-cloak class="mt-3">
            <flux:input x-ref="field" data-testid="queue-search-field" size="sm" icon="magnifying-glass" wire:model.live.debounce.300ms="search" placeholder="Nome, telefone ou protocolo" aria-label="Buscar na fila" autocomplete="off" />
        </div>

        {{-- Três visões do dia a dia sempre à mão; as duas raras (triagem do bot e histórico recente) ficam no menu "Mais". --}}
        @php
            $more = ['pendentes' => 'Pendentes', 'encerrados' => 'Encerrados'];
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

        @if ($tab !== 'encerrados')
            <div class="mt-2 flex justify-end">
                <flux:button size="sm" variant="subtle" icon="arrows-up-down" wire:click="setQueueSort('{{ $queueSort->other()->value }}')" data-testid="queue-sort" aria-label="Ordem da fila: {{ $queueSort->label() }}" tooltip="Trocar para {{ $queueSort->other()->label() }}" class="text-xs!">{{ $queueSort->label() }}</flux:button>
            </div>
        @endif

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
                <button
                    type="button"
                    wire:click="$parent.select({{ $item->id }})"
                    x-on:click="$store.openTicket.set({{ $item->id }})"
                    x-bind:aria-current="$store.openTicket.is({{ $item->id }})"
                    wire:key="closed-{{ $item->id }}"
                    class="group flex w-full items-start gap-3 px-4 {{ $compact ? 'py-2' : 'py-3' }} text-start hover:bg-muted aria-[current=true]:bg-muted"
                >
                    <span class="shrink-0 self-center">
                        <x-avatar :src="$item->contact->avatarUrl()" :name="$item->contact->label()" shape="round" size="lg" decorative />
                    </span>

                    <span class="min-w-0 flex-1">
                        <span class="flex items-baseline justify-between gap-2">
                            <span data-testid="closed-card-name" class="min-w-0 flex-1 truncate text-sm font-semibold text-ink">{{ $item->contact->label() }}</span>
                            <span data-testid="closed-card-time" class="shrink-0 whitespace-nowrap tabular-nums text-xs text-ink-3">{{ $item->closed_at?->timezone($tz)->format('d/m H:i') }}</span>
                        </span>
                        <span class="mt-1 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-xs text-ink-2">
                            <x-status-badge :status="$item->status" data-testid="card-status" />
                            <span data-testid="card-protocol" class="shrink-0 font-mono text-xs text-ink-3">{{ $item->protocol }}</span>
                            <span class="truncate">{{ $item->closeReason?->name ?? $item->closed_reason?->label() }}</span>
                        </span>
                    </span>
                </button>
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
        @php
            // Quem espera gente vem primeiro; a triagem do bot fica no fim, recolhida (na visão "Pendentes" ela é a lista inteira).
            $botInline = $tab === 'pendentes';
            $sections = array_filter([['Aguardando', $waiting], ['Em atendimento', $active], $botInline ? ['Pendente', $pending] : null]);
        @endphp
        @foreach ($sections as [$heading, $group])
            @if ($group->isNotEmpty())
                {{-- Fixo no topo ao rolar: a seção continua nomeada no meio de uma fila longa. Neutro: cor fica para o estado (o âmbar é só "perto de estourar"). --}}
                <h2 class="sticky top-0 z-10 bg-surface px-4 pt-2 pb-2 text-xs font-bold tracking-wider text-ink-2 uppercase {{ $loop->first ? '' : 'mt-4' }}">
                    {{ $heading }} · {{ $group->count() }}
                </h2>

                @foreach ($group as $item)
                    @include('livewire.inbox.queue-card')
                @endforeach
            @endif
        @endforeach

        @if (! $botInline && $pending->isNotEmpty())
            <x-disclosure :open="$searching || ($openTicketId && $pending->contains(fn ($p) => $p->id === $openTicketId))" testid="queue-bot-section" :title="'Na automação · '.$pending->count()" class="mt-4 [&>summary]:px-4">
                @foreach ($pending as $item)
                    @include('livewire.inbox.queue-card')
                @endforeach
            </x-disclosure>
        @endif

        @if ($pending->isEmpty() && $waiting->isEmpty() && $active->isEmpty())
            @if ($searching)
                <x-empty-state compact icon="magnifying-glass" :title="'Nada encontrado para «'.trim($search).'».'" />
            @else
                <x-empty-state compact icon="inbox" title="Nenhum ticket por aqui." />
            @endif
        @endif
        @endif
    </div>
</section>
