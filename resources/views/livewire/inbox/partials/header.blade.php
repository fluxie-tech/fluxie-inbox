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
