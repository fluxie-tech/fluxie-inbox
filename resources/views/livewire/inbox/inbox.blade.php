@php
    $tz = config('app.display_timezone');
@endphp

<div
    data-open-ticket="{{ $ticketId }}"
    class="grid min-h-0 flex-1 grid-cols-1 bg-surface lg:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)] {{ $ticket ? '2xl:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)_var(--details-w,320px)]' : '2xl:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)]' }}"
    x-data="ticketDetails"
    x-bind:style="details ? '' : '--details-w: 0px'"
    data-client-presence="{{ json_encode($clientPresence, JSON_THROW_ON_ERROR) }}"
    data-presence-ttl="{{ config('presence.state_ttl_seconds') }}"
>
    {{-- Limpeza dos rascunhos vencidos ou de ticket encerrado, uma vez por carga (resources/js/composer-mode.js) --}}
    <div class="hidden" x-data="draftCleanup($wire, {{ auth()->id() }})"></div>

    {{-- Lista --}}
    <section class="flex min-h-0 flex-col border-e border-line {{ $ticket ? 'hidden lg:flex' : '' }}">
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
                        wire:click="select({{ $item->id }})"
                        wire:key="closed-{{ $item->id }}"
                        class="flex w-full items-start gap-3 px-4 {{ $compact ? 'py-2' : 'py-3' }} text-start hover:bg-muted {{ $ticketId === $item->id ? 'bg-muted' : '' }}"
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
                <x-disclosure :open="$searching || ($ticketId && $pending->contains(fn ($p) => $p->id === $ticketId))" testid="queue-bot-section" :title="'Na automação · '.$pending->count()" class="mt-4 [&>summary]:px-4">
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

    {{-- Conversa --}}
    {{-- `@container`: o cabeçalho e o compositor mudam pela largura desta coluna (muda com a sidebar aberta ou fechada e com o painel de detalhes), não pela da janela. --}}
    <section data-testid="conversation-column" class="@container flex min-h-0 flex-col bg-canvas {{ $ticket ? '' : 'hidden lg:flex' }}">
        @if ($ticket)
            @php
                $name = $ticket->contact->label();
            @endphp

            <header class="flex flex-wrap items-center 2xl:flex-nowrap gap-x-3 gap-y-1 border-b border-line bg-surface px-4 py-2">
                <flux:button variant="subtle" size="sm" icon="arrow-left" class="lg:hidden" wire:click="$set('ticketId', null)" aria-label="Voltar para a lista" />
                <x-avatar :src="$ticket->contact->avatarUrl()" :name="$name" shape="round" size="lg" decorative />

                <div class="min-w-0 flex-1 basis-56 2xl:basis-0">
                    <div data-testid="header-title" class="flex flex-nowrap items-center gap-x-2 text-base font-semibold text-ink">
                        <span class="max-w-full min-w-0 truncate" title="{{ $name }}">{{ $name }}</span>
                        <x-status-badge :status="$ticket->status" class="shrink-0" />
                        @if ($ticket->auto_close_paused_at)
                            <x-keep-open-lock />
                        @endif
                    </div>
                    {{-- SLA no começo da linha de baixo (Pencil). Coluna estreita: o protocolo desce de linha (min-w-24) em vez de sumir; o SLA quebra o texto em vez de estourar a largura. --}}
                    <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
                        @if ($ticket->status !== \App\Enums\TicketStatus::ENCERRADO && $ticket->waiting_since !== null && $ticket->sla_due_at !== null)
                            @php
                                $slaState = $ticket->slaState();
                            @endphp
                            <span data-testid="header-sla" class="min-w-0 text-xs font-medium {{ $slaState === 'estourou' ? 'text-danger' : ($slaState === 'perto' ? 'text-warn' : 'text-ink') }}" role="status">
                                @if ($slaState === 'estourou')
                                    SLA estourado: venceu {{ app(\App\Services\Inbox\BusinessHours::class)->whenLabel($ticket->sla_due_at, now()) }}
                                @else
                                    Responder até {{ app(\App\Services\Inbox\BusinessHours::class)->whenLabel($ticket->sla_due_at, now()) }}
                                @endif
                            </span>
                        @endif
                        <x-conversation-header-line :ticket="$ticket" :tz="$tz" :show-channel="$showChannel" />
                    </div>
                    @if ($ticket->status === \App\Enums\TicketStatus::ENCERRADO)
                        <p class="max-h-16 overflow-y-auto text-xs break-words text-ink-2">
                            @if ($ticket->closeReason)
                                <x-status-badge tone="neutral" class="me-1">{{ $ticket->closeReason->name }}</x-status-badge>
                            @elseif ($ticket->closed_reason)
                                <x-status-badge tone="neutral" class="me-1">{{ $ticket->closed_reason->label() }}</x-status-badge>
                            @endif
                            @if ($ticket->close_summary){{ $ticket->close_summary }}@endif
                        </p>
                    @endif
                </div>

                {{-- Iniciais de quem mais está vendo esta conversa (resources/js/ticket-presence.js); o key refaz o componente ao trocar de conversa. --}}
                @if ($ticket->status !== \App\Enums\TicketStatus::ENCERRADO)
                    <div wire:key="presence-viewers-{{ $ticket->id }}" data-presence-viewers="{{ $ticket->id }}" x-data="ticketViewers({{ $ticket->id }})" x-cloak x-show="any" class="flex shrink-0 items-center -space-x-1.5" role="group" aria-label="Vendo esta conversa">
                        <template x-for="viewer in shown" x-bind:key="viewer.id">
                            <span class="inline-flex size-6 items-center justify-center rounded-full border border-surface bg-accent-soft text-xs font-semibold text-accent-content" x-bind:title="viewer.name" x-text="viewer.initials"></span>
                        </template>
                        <span class="ps-2.5 text-xs font-medium text-ink-2" x-text="extraLabel"></span>
                        <span class="sr-only" role="status" x-text="description"></span>
                    </div>
                @endif

                {{-- Abaixo de 2xl as ações ficam sempre na própria linha: o nome tem a largura toda e a altura não muda quando o Assumir some. Em 2xl+ ficam na linha do nome, para não pularem quando os Detalhes abrem ao lado. --}}
                <div class="ms-auto flex flex-wrap items-center justify-end gap-2 max-2xl:basis-full 2xl:shrink-0">
                    <flux:button size="sm" variant="subtle" icon="information-circle" class="2xl:hidden" x-on:click="sheet = true" aria-controls="ticket-details">Detalhes</flux:button>
                    <flux:button size="sm" variant="subtle" icon="information-circle" class="max-2xl:hidden" x-on:click="toggle()" aria-controls="ticket-details" x-bind:aria-expanded="details.toString()" x-bind:aria-label="details ? 'Recolher detalhes' : 'Mostrar detalhes'" />

                    {{-- Transferir (setor e, se quiser, pessoa) é ação central do atendente: visível em toda largura; as ações quebram de linha antes de sumir. --}}
                    @if ($canTransfer)
                        <flux:button data-testid="header-transfer" size="sm" icon="arrows-right-left" wire:click="openPanel('transfer')">Transferir</flux:button>
                    @endif

                    @if ($canClaim)
                        <flux:button variant="primary" size="sm" icon="check" wire:click="claim" wire:loading.attr="disabled">Assumir</flux:button>
                    @endif

                    @if ($canTakeover)
                        <flux:button size="sm" icon="arrow-uturn-left" wire:click="takeover({{ $ticket->assigned_user_id }})" data-confirm="Tomar este ticket de {{ $ticket->assignee?->name }}?" data-confirm-label="Tomar" data-confirm-tone="primary">Tomar</flux:button>
                    @endif

                    {{-- Ações menos frequentes num menu, só para quem pode encerrar: "Não fecha sozinho" (com a rotina ligada) e "Silenciar alarme do SLA" (com o SLA estourado, ou já silenciado, para poder religar). --}}
                    @php
                        $canPauseAutoClose = $canClose && \App\Settings\AutoCloseSettings::enabled();
                        $slaMuted = $ticket->isSlaAlarmMuted();
                        $canMuteSla = $canClose && ($slaMuted || $ticket->slaState() === 'estourou');
                    @endphp
                    @if ($canPauseAutoClose || $canMuteSla)
                        <flux:dropdown position="bottom" align="end">
                            <flux:button size="sm" icon="ellipsis-horizontal" aria-label="Mais ações" title="Mais ações" />

                            <flux:menu data-testid="header-more-menu">
                                @if ($canPauseAutoClose)
                                    <flux:menu.item icon="lock-closed" :icon-trailing="$ticket->auto_close_paused_at ? 'check' : null" wire:click="toggleAutoClosePause({{ $ticket->auto_close_paused_at ? 'false' : 'true' }})">Não fecha sozinho
                                        @if ($ticket->auto_close_paused_at)
                                            <span class="sr-only">(ligado)</span>
                                        @endif
                                    </flux:menu.item>
                                @endif
                                @if ($canMuteSla)
                                    <flux:menu.item icon="bell-slash" :icon-trailing="$slaMuted ? 'check' : null" wire:click="toggleSlaAlarm({{ $slaMuted ? 'false' : 'true' }})">Silenciar alarme do SLA
                                        @if ($slaMuted)
                                            <span class="sr-only">(ligado)</span>
                                        @endif
                                    </flux:menu.item>
                                @endif
                            </flux:menu>
                        </flux:dropdown>
                    @endif

                    @if ($canClose)
                        {{-- Afastado das outras ações: encerrar não é vizinho de transferir. Cheio (cor da marca) para ser a ação que se acha
                             de relance; a marca é escura no claro e clara no escuro, então o destaque vale nos dois temas. --}}
                        <flux:button size="sm" variant="primary" class="ms-3" wire:click="openPanel('close')">Encerrar</flux:button>
                    @endif
                </div>
            </header>

            @if ($panel === 'transfer')
                <form wire:key="panel-transfer" wire:submit="transfer" x-data="inboxPanel" x-on:keydown.escape.window="escape" class="flex flex-wrap items-end gap-3 border-b border-line bg-surface px-4 py-3">
                    {{-- Setor atual que não recebe tickets (desativado ou nenhum) segue como primeira opção, marcada e válida só junto com uma pessoa. --}}
                    @php
                        $currentOutside = $ticket->sector_id === null || ! $sectors->contains('id', $ticket->sector_id);
                        $chosenSector = $sectors->firstWhere('id', $transferSectorId) ?? ($transferSectorId === $ticket->sector_id ? $ticket->sector : null);
                    @endphp
                    <div class="w-48">
                        <flux:select size="sm" wire:model.live="transferSectorId" label="Transferir para o setor" :placeholder="$currentOutside ? null : 'Escolha o setor'">
                            @if ($currentOutside)
                                <flux:select.option :value="$ticket->sector_id ?? ''">{{ $ticket->sector?->name ?? 'Fila geral' }} (atual)</flux:select.option>
                            @endif
                            @foreach ($sectors as $sector)
                                <flux:select.option :value="$sector->id">{{ $sector->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    @if ($canTransferToPerson)
                        <div class="w-80" x-data="onlineOptions">
                            <flux:select size="sm" wire:model="transferUserId" label="Pessoa (opcional)">
                                <flux:select.option value="">Ninguém: vai para a fila do setor</flux:select.option>
                                @if ($people['members']->isNotEmpty())
                                    <flux:select.group :label="$chosenSector?->name ?? 'Atendentes'">
                                        @foreach ($people['members'] as $person)
                                            <flux:select.option :value="$person->id" data-online-user="{{ $person->id }}">{{ $person->name }} · {{ $person->handling_count }} em atendimento</flux:select.option>
                                        @endforeach
                                    </flux:select.group>
                                @endif
                                @if ($people['supervision']->isNotEmpty())
                                    <flux:select.group label="Supervisão">
                                        @foreach ($people['supervision'] as $person)
                                            <flux:select.option :value="$person->id" data-online-user="{{ $person->id }}">{{ $person->name }} · {{ $person->handling_count }} em atendimento</flux:select.option>
                                        @endforeach
                                    </flux:select.group>
                                @endif
                            </flux:select>
                        </div>
                    @endif
                    <div class="min-w-72 flex-1">
                        <flux:input size="sm" wire:model="transferNote" name="transferNote" label="Nota (opcional, só para a equipe)" maxlength="500" />
                    </div>
                    <flux:button type="submit" variant="primary" size="sm">Transferir</flux:button>
                    <flux:button type="button" size="sm" variant="subtle" x-on:click="close">Cancelar</flux:button>
                </form>
            @elseif ($panel === 'close')
                {{-- Uma linha (motivo + botões) para não engolir a conversa; o resumo abre sozinho quando o motivo exige e, nos outros casos,
                     fica a um clique ("Adicionar resumo"). --}}
                <form wire:key="panel-close" wire:submit="close" x-data="inboxPanel" x-on:keydown.escape.window="escape" class="space-y-2 border-b border-line bg-surface px-4 py-3">
                    <p class="text-xs text-ink-3">Encerrar {{ $ticket->protocol }}. A próxima mensagem do cliente abre um ticket novo.</p>
                    <div x-data="{ summary: false }" class="space-y-2">
                        <div class="flex flex-wrap items-start gap-2">
                            <div class="w-56">
                                <flux:select size="sm" wire:model.live="closeReasonId" aria-label="Motivo do encerramento" placeholder="Motivo do encerramento">
                                    @foreach ($closeReasons as $closeReason)
                                        <flux:select.option :value="$closeReason->id">{{ $closeReason->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                <flux:error name="closeReasonId" />
                            </div>
                            <flux:button type="submit" variant="primary" size="sm">Encerrar ticket</flux:button>
                            <flux:button type="button" size="sm" variant="subtle" x-on:click="close">Cancelar</flux:button>
                            @unless ($summaryRequired)
                                <flux:button type="button" size="sm" variant="ghost" icon="plus" x-show="! summary" x-on:click="summary = true" class="ms-auto">Adicionar resumo</flux:button>
                            @endunless
                        </div>
                        <div data-testid="close-summary" @unless ($summaryRequired || $errors->has('closeSummary')) x-show="summary" x-cloak @endunless>
                            <flux:textarea wire:model="closeSummary" rows="2" resize="vertical" label="Resumo do atendimento" placeholder="O que foi pedido e o que ficou combinado" maxlength="500" :description:trailing="($summaryRequired ? 'Obrigatório para este motivo.' : 'Opcional.').' Aparece no histórico do contato e na auditoria.'" />
                        </div>
                    </div>
                </form>
            @endif

            @if ($ticket->status === \App\Enums\TicketStatus::PENDENTE)
                <div class="border-b border-line bg-surface px-4 py-2 text-xs text-ink-2" role="status">Em triagem automática: a Automação ainda conduz esta conversa. Você pode ler e transferir.</div>
            @endif

            @if ($previous)
                <div class="border-b border-line px-4 py-1.5 text-xs">
                    <flux:button type="button" size="xs" variant="subtle" icon="arrow-left" wire:click="goBack">Voltar ao ticket anterior ({{ $previous->protocol ?? '#'.$previous->id }})</flux:button>
                </div>
            @endif

            @if ($notice)
                <div class="border-b border-warn-line bg-warn-soft px-4 py-2 text-sm text-warn" role="alert">{{ $notice }}</div>
            @endif

            <div class="vt-talk-list flex min-h-0 flex-1 flex-col-reverse overflow-y-auto bg-talk px-4 py-4">
                {{-- Coluna de leitura: a rolagem e a largura ficam na área da conversa, que acompanha a tela. --}}
                <div data-testid="reading-column" class="flex flex-col-reverse w-full has-[[data-empty-state]]:min-h-full">
                    {{-- Primeiro filho de um `flex-col-reverse` fica no fim da conversa: o "digitando…" do cliente, como uma bolha dele. --}}
                    <div x-cloak x-show="$store.clientPresence.label({{ $ticket->id }})" class="flex justify-start pt-2" role="status" aria-live="polite">
                        <div class="animate-pulse rounded-lg bg-surface px-2.5 py-1.5 shadow-[0_1px_0.5px_rgb(0_0_0/0.13)] text-sm font-medium text-accent-content" x-text="$store.clientPresence.label({{ $ticket->id }})"></div>
                    </div>
                    <livewire:inbox.transcript :ticket-id="$ticket->id" :key="'transcript-'.$ticket->id" />
                </div>
            </div>

            {{-- Modo Responder/Nota privada e rascunhos por modo: ver resources/js/composer-mode.js. Quem só pode assumir também tem o campo: o envio assume (ver ReplyClaim). --}}
            @php
                $canCompose = $canReply || ($canClaim && $ticket->channel->active);
            @endphp
            <footer
                wire:key="footer-{{ $ticket->id }}-{{ $canCompose ? 'reply' : 'read' }}"
                @if ($canCompose)
                    x-data="composerMode($wire, {{ $ticket->id }}, {{ auth()->id() }})"
                    x-on:keydown.alt.p.window.prevent="toggle()"
                    x-on:note-from-message.window="addToNote($event.detail)"
                    x-on:emoji-insert="insert($event.detail)"
                    x-on:composer-focus.window="focusField()"
                    x-on:attachments-changed="attachmentsChanged()"
                    x-bind:class="mode === 'note' ? 'border-warn-line bg-warn-soft' : 'border-line bg-surface'"
                @endif
                class="border-t p-3 {{ $canCompose ? '' : 'border-line bg-surface' }}"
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

                    @if ($canCompose && $ticket->channel->status !== \App\Enums\ChannelStatus::WORKING)
                        <p class="mb-1.5 truncate rounded-md bg-warn-soft px-3 py-1.5 text-xs text-warn" role="status" title="O WhatsApp deste canal está desconectado. As mensagens ficam aguardando e saem sozinhas quando a conexão voltar (por até 24 h).">O WhatsApp deste canal está desconectado. As mensagens ficam aguardando e saem sozinhas quando a conexão voltar (por até 24 h).</p>
                    @endif

                    @if ($canCompose)
                        @if (! $canReply)
                            {{-- Sem dono: com colega na conversa (ou presença ainda desconhecida) fica o Assumir; sem colega, o campo e o envio assume. --}}
                            <div data-claim-prompt x-cloak x-show="$store.ticketPresence.colleagueViewing({{ $ticket->id }}) && !(filled || $wire.attachments.length > 0)" class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm text-ink-3">Assuma o ticket para responder.<span class="ml-1 empty:hidden" x-text="$store.ticketPresence.colleagueLabel({{ $ticket->id }})"></span></p>
                                <flux:button variant="primary" size="sm" icon="check" wire:click="claim" wire:loading.attr="disabled">Assumir</flux:button>
                            </div>
                            {{-- Colega chegou com texto ou anexo já no campo: o campo fica (perder o foco no meio da digitação é pior); só o aviso aparece. --}}
                            <p data-claim-colleague x-cloak x-show="$store.ticketPresence.colleagueLabel({{ $ticket->id }}) && (filled || $wire.attachments.length > 0)" class="mb-1.5 text-xs text-ink-3" role="status" x-text="$store.ticketPresence.colleagueLabel({{ $ticket->id }})"></p>
                        @endif

                        <div
                            wire:key="composer-{{ $ticket->id }}-{{ $canReply ? 'reply' : 'claim' }}"
                            @if (! $canReply) data-claim-composer x-cloak x-show="!$store.ticketPresence.colleagueViewing({{ $ticket->id }}) || filled || $wire.attachments.length > 0" @endif
                            x-data="attachTray($wire, {{ $ticket->id }})"
                            x-on:dragover.prevent="dragging = true"
                            x-on:dragleave.prevent="dragging = false"
                            x-on:drop.prevent="drop($event)"
                            x-on:paste="paste($event)"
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
                            <div wire:ignore x-data="voiceRecorder($wire, {{ $ticket->id }})" x-on:voice-start.window="start()">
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

                            <form data-testid="composer-form" x-on:submit.prevent="uploading === 0 && submit()" x-on:input="onInput($event)" x-on:click="caretMoved($event)" x-on:keyup="caretMoved($event)" x-on:focusout="closeMention()" class="flex flex-col gap-2" x-show="!voiceBusy">
                                <input
                                    type="file"
                                    multiple
                                    class="hidden"
                                    x-ref="picker"
                                    aria-label="Escolher arquivos"
                                    accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.csv,.mp3,.ogg,.m4a,.mp4"
                                    x-on:change="pickFiles($event)"
                                >
                                {{-- Linha 1: abas Responder/Nota. Linha 2: ferramentas, campo e mic (vira Enviar com texto ou arquivo). --}}
                                <div data-testid="composer-modes">
                                    {{-- Mesmo desenho do controle segmentado do Flux (abas da fila): trilho h-8, opção escolhida em superfície; o modo Nota fica âmbar. --}}
                                    <div class="inline-flex h-8 rounded-lg bg-muted p-[3px]" role="tablist" aria-label="Tipo de envio">
                                        <button type="button" role="tab" data-testid="mode-reply" x-on:click="toggle('reply')" x-bind:aria-selected="mode === 'reply'" x-bind:class="mode === 'reply' ? 'bg-surface text-ink shadow-xs ring-1 ring-line' : 'text-ink-2 hover:text-ink'" class="flex items-center rounded-md px-3 text-sm font-medium whitespace-nowrap">Responder</button>
                                        <button type="button" role="tab" data-testid="mode-note" x-on:click="toggle('note')" x-bind:aria-selected="mode === 'note'" x-bind:class="mode === 'note' ? 'bg-warn-soft text-warn shadow-xs ring-1 ring-warn-line' : 'text-ink-2 hover:text-ink'" class="flex items-center gap-1.5 rounded-md px-3 text-sm font-medium whitespace-nowrap"><flux:icon.lock-closed variant="micro" class="size-3.5" />Nota privada</button>
                                    </div>
                                </div>
                                {{-- Coluna larga (@md): uma linha só. Coluna estreita (1280 px com o painel de contato aberto): o campo ocupa a linha de cima e as ferramentas ficam embaixo. --}}
                                <div data-testid="composer-tools" class="flex flex-wrap items-end gap-2">
                                {{-- Seletor de emoji: o elemento vive no Alpine (wire:ignore); ver resources/js/emoji-picker.js --}}
                                <div class="relative" wire:ignore x-data="emojiPicker" x-on:keydown.escape.window.capture="close(true, $event)" x-on:click.outside="close()">
                                    <flux:button type="button" variant="subtle" icon="face-smile" aria-label="Emoji" title="Emoji" aria-haspopup="dialog" x-bind:aria-expanded="open.toString()" x-on:click="toggle()" />
                                    <div x-ref="panel" x-show="open" x-cloak x-transition:enter="transition duration-150 ease-[cubic-bezier(0.23,1,0.32,1)]" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition duration-100 ease-out" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" role="dialog" aria-label="Seletor de emoji" class="origin-bottom-left absolute bottom-full start-0 z-20 mb-2 overflow-hidden rounded-lg border border-line shadow-lg"></div>
                                </div>
                                <flux:button type="button" variant="subtle" icon="paper-clip" aria-label="Anexar arquivo" title="Anexar arquivo" x-show="mode === 'reply'" x-on:click="$refs.picker.click()" />

                                <div class="relative" x-on:keydown.escape.window.capture="closeQuickReplies($event)" x-on:click.outside="$wire.showQuickReplies && $wire.set('showQuickReplies', false)">
                                    {{-- Coluna muito estreita (celular): o gatilho vira "+", e a lista é a mesma. --}}
                                    <flux:button type="button" variant="subtle" icon="bolt" class="@max-sm:hidden" aria-label="Respostas rápidas" title="Respostas rápidas" aria-haspopup="true" aria-expanded="{{ $showQuickReplies ? 'true' : 'false' }}" wire:click="toggleQuickReplies" />
                                    <flux:button type="button" variant="subtle" icon="plus" class="@sm:hidden" aria-label="Mais ações do compositor" title="Mais ações: respostas rápidas" aria-haspopup="true" aria-expanded="{{ $showQuickReplies ? 'true' : 'false' }}" wire:click="toggleQuickReplies" />
                                    @if ($showQuickReplies)
                                        <div data-testid="quick-replies-popover" class="absolute bottom-full start-0 z-20 mb-2 w-72 max-w-[80vw] overflow-hidden rounded-lg border border-line bg-surface text-sm shadow-lg">
                                            <p class="border-b border-line px-3 py-2 text-xs font-semibold text-ink-2">Respostas rápidas</p>
                                            @forelse ($this->allQuickReplies() as $reply)
                                                <button type="button" data-body="{{ $reply->body }}" class="flex w-full gap-2 px-3 py-2 text-start hover:bg-surface-2 focus-visible:bg-surface-2" wire:key="qr-all-{{ $reply->id }}" x-on:click="insertQuickReply($el.dataset.body)">
                                                    <code class="shrink-0 font-semibold">/{{ $reply->shortcut }}</code>
                                                    <span class="truncate text-ink-2">{{ $reply->body }}</span>
                                                </button>
                                            @empty
                                                <p class="px-3 py-3 text-ink-3">Nenhuma resposta rápida. Cadastre em Configuração.</p>
                                            @endforelse
                                        </div>
                                    @endif
                                </div>

                                <div class="min-w-0 flex-1 order-first basis-full @md:order-none @md:basis-0" x-data="typingPresence($wire, {{ $ticket->id }})" x-on:composer-mode.window="$event.detail === 'note' && stop()">
                                    @if (str_starts_with($draft, '/') && ($suggestions = $this->quickReplies())->isNotEmpty())
                                        <ul class="mb-2 divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface text-sm" role="listbox" aria-label="Respostas rápidas">
                                            @foreach ($suggestions as $suggestion)
                                                <li wire:key="qr-{{ $suggestion->id }}">
                                                    <button type="button" class="flex w-full gap-2 px-3 py-2 text-start hover:bg-surface-2" wire:click="useQuickReply({{ $suggestion->id }})">
                                                        <code class="shrink-0 font-semibold">/{{ $suggestion->shortcut }}</code>
                                                        <span class="truncate text-ink-2">{{ $suggestion->body }}</span>
                                                    </button>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    {{-- Lista do @ (só no modo nota): ver resources/js/composer-mode.js e mention-search.js. Setas e Enter só valem com ela aberta. --}}
                                    <ul id="mention-list" x-show="mentionOpen" x-cloak role="listbox" aria-label="Mencionar colega" x-on:keydown.escape.window.capture="closeMention($event)" class="mb-2 divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface text-sm">
                                        <template x-for="(item, index) in mentionItems" x-bind:key="item.id">
                                            <li role="option" x-bind:id="item.domId" x-bind:aria-selected="mentionActive === index" x-bind:class="mentionActive === index ? 'bg-surface-2' : ''" x-on:mousedown.prevent x-on:click="pickMention(item)" class="cursor-pointer px-3 py-2 text-ink hover:bg-surface-2" x-text="item.name"></li>
                                        </template>
                                    </ul>
                                    <p class="sr-only" role="status" aria-live="polite" x-text="mentionStatus"></p>
                                    {{-- 40 px numa linha, a altura dos botões ao lado (alinhados pela base); cresce sozinho com o texto, sem alça de redimensionar. --}}
                                    <flux:textarea wire:model="draft" rows="auto" resize="none" class="py-[9px]!" placeholder="Escreva uma resposta" x-bind:placeholder="mode === 'note' ? 'Nota privada: só a equipe vê' : 'Escreva uma resposta'" aria-label="Mensagem" x-bind:aria-autocomplete="mode === 'note' ? 'list' : null" x-bind:aria-controls="mode === 'note' ? 'mention-list' : null" x-bind:aria-activedescendant="mentionActiveId" x-on:keydown="mentionKey($event)" x-on:input="$event.isTrusted && mode === 'reply' && input($event.target.value)" x-on:blur="stop()" x-on:input.debounce.250ms="$event.target.value.startsWith('/') && $wire.$set('draft', $event.target.value)" x-on:keydown.enter="enter($event, uploading)" />
                                    @error('draft')
                                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                                @if ($attachments === [])
                                    <flux:button type="button" variant="subtle" icon="microphone" class="@max-md:ms-auto" aria-label="Gravar áudio" title="Gravar áudio" x-show="mode === 'reply' && !filled" x-on:click="$dispatch('voice-start')" />
                                    <flux:button type="submit" variant="primary" icon="paper-airplane" class="@max-md:ms-auto" aria-label="Enviar" title="Enviar" x-show="mode === 'reply' && filled" x-bind:disabled="uploading > 0" />
                                @else
                                    <flux:button type="submit" variant="primary" icon="paper-airplane" class="@max-md:ms-auto" aria-label="Enviar" title="Enviar" x-show="mode === 'reply'" x-bind:disabled="uploading > 0" />
                                @endif
                                <button type="submit" x-show="mode === 'note'" x-cloak class="@max-md:ms-auto inline-flex h-10 shrink-0 items-center rounded-lg bg-warn px-4 text-sm font-medium text-warn-foreground hover:brightness-95 disabled:opacity-50" x-bind:disabled="uploading > 0">Salvar nota</button>
                                </div>
                                <p x-show="mode === 'note'" x-cloak class="basis-full text-xs text-warn" role="status">Só a equipe vê. O cliente não recebe esta nota. Digite @ para avisar um colega. (Alt+P alterna)</p>
                            </form>
                        </div>
                    @elseif ($ticket->status === \App\Enums\TicketStatus::ENCERRADO)
                        <p class="text-center text-sm text-ink-3">Ticket encerrado. Somente leitura.</p>
                    @elseif (! $ticket->channel->active)
                        <p class="text-center text-sm text-ink-3" role="status">Canal desativado. Reative para responder.</p>
                    @elseif ($ticket->status === \App\Enums\TicketStatus::PENDENTE)
                        <p class="text-center text-sm text-ink-3" role="status">Em triagem automática. Transfira para um setor para um atendente responder.</p>
                    @elseif ($ticket->assigned_user_id === null)
                        <p class="text-center text-sm text-ink-3">Assuma o ticket para responder.</p>
                    @else
                        <p class="text-center text-sm text-ink-3">Só o responsável responde este ticket.</p>
                    @endif
                </div>
            </footer>
        @else
            @php
                $nearest = $summary['nearest'];
            @endphp
            <div data-testid="queue-summary" class="grid flex-1 place-items-center p-6">
                <div class="w-full max-w-sm space-y-4 text-center">
                    <div class="flex items-center justify-center gap-8 text-sm text-ink-2">
                        <p>Aguardando <span data-testid="summary-waiting" class="ms-1 tabular-nums text-base font-semibold text-ink">{{ $summary['waiting'] }}</span></p>
                        <p>Meus <span data-testid="summary-mine" class="ms-1 tabular-nums text-base font-semibold text-ink">{{ $summary['mine'] }}</span></p>
                    </div>

                    @if ($nearest)
                        <flux:button data-testid="summary-nearest" variant="filled" class="h-auto! w-full justify-start! py-2!" wire:click="select({{ $nearest->id }})">
                            <span class="flex min-w-0 flex-col items-start gap-0.5 text-start">
                                <span class="text-xs text-ink-3">Próximo a atender</span>
                                <span class="max-w-full truncate text-sm text-ink"><span class="font-mono">{{ $nearest->protocol }}</span> · {{ $nearest->contact->label() }}</span>
                                <span class="text-xs {{ $nearest->sla_due_at->isPast() ? 'text-danger' : 'text-ink-2' }}">{{ $nearest->sla_due_at->isPast() ? 'Venceu ' : 'Responder até ' }}{{ app(\App\Services\Inbox\BusinessHours::class)->whenLabel($nearest->sla_due_at, now()) }}</span>
                            </span>
                        </flux:button>
                    @endif

                    <p class="text-sm text-ink-3">Escolha uma conversa à esquerda.</p>
                </div>
            </div>
        @endif
    </section>

    <livewire:inbox.new-conversation />

    {{-- Detalhes --}}
    @if ($ticket)
        <x-ticket-details :ticket="$ticket" :tz="$tz" />
    @endif
</div>
