{{-- Cabeçalho da conversa aberta (nome, estado, espera e SLA, presença e ações). Recebe do componente `$ticket`, `$showChannel`, `$canClose` e `$canTransfer`; `$tz` vem do bloco PHP de `inbox.blade.php`. Assumir e "Assumir de <nome>" não ficam aqui: o lugar de pegar a conversa é a barra do compositor. --}}
@php
    $name = $ticket->contact->label();
    $closed = $ticket->status === \App\Enums\TicketStatus::ENCERRADO;
    $isOwner = $ticket->assigned_user_id === auth()->id();
    $waiting = ! $closed && $ticket->waiting_since !== null;
    $slaState = $waiting && $ticket->sla_due_at !== null ? $ticket->slaState() : null;
@endphp

<header wire:key="conversation-header" class="flex flex-wrap items-center 2xl:flex-nowrap gap-x-3 gap-y-1 border-b border-line bg-surface px-4 py-2">
    <flux:button variant="subtle" size="sm" icon="arrow-left" class="lg:hidden" wire:click="deselect" aria-label="Voltar para a lista" />
    <x-avatar :src="$ticket->contact->avatarUrl()" :name="$name" shape="round" size="lg" decorative />

    <div class="min-w-0 flex-1 basis-56 2xl:basis-0">
        <div data-testid="header-title" class="flex flex-nowrap items-center gap-x-2 text-base font-semibold text-ink">
            <span class="max-w-full min-w-0 truncate" title="{{ $name }}">{{ $name }}</span>
            <x-status-badge :status="$ticket->status" class="shrink-0" />
            @if ($ticket->auto_close_paused_at)
                <x-keep-open-lock />
            @endif
        </div>
        {{-- O leitor de tela só anuncia o texto que muda numa região que já existia, e a chave por conversa evita anunciar a troca de ticket. O texto só muda quando o SLA muda de estado (perto, estourado); os minutos da espera ficam fora da região. --}}
        <div wire:key="header-sla-{{ $ticket->id }}" role="status" aria-live="polite" class="sr-only">{{ match ($slaState) { 'estourou' => 'SLA estourado', 'perto' => 'SLA perto de estourar', default => '' } }}</div>
        <x-conversation-header-line :ticket="$ticket" :tz="$tz" :show-channel="$showChannel">
            @if ($waiting)
                <span aria-hidden="true">·</span>
                <span data-testid="header-wait" class="shrink-0 whitespace-nowrap font-medium {{ $slaState === 'estourou' ? 'text-danger' : ($slaState === 'perto' ? 'text-warn' : 'text-ink-2') }}">{{ \App\Support\WaitLabel::header($ticket->waiting_since, now(), $ticket->sla_due_at !== null ? \App\Settings\CompanySettings::slaMinutes() : null) }}</span>
            @endif
        </x-conversation-header-line>
    </div>

    {{-- Iniciais de quem mais está vendo esta conversa (resources/js/ticket-presence.js); o key refaz o componente ao trocar de conversa. --}}
    @if ($ticket->status !== \App\Enums\TicketStatus::ENCERRADO)
        {{-- O invólucro (`contents`) e a região viva ficam sempre no DOM: o leitor de tela só anuncia o texto que muda numa região que já existia; o `x-show` fica no grupo visível. --}}
        <div wire:key="presence-viewers-{{ $ticket->id }}" data-presence-viewers="{{ $ticket->id }}" x-data="ticketViewers({{ $ticket->id }})" class="contents">
            <div x-cloak x-show="any" class="flex shrink-0 items-center -space-x-1.5" role="group" aria-label="Vendo esta conversa">
                <template x-for="viewer in shown" x-bind:key="viewer.id">
                    <span class="inline-flex size-6 items-center justify-center rounded-full border border-surface bg-accent-soft text-xs font-semibold text-accent-content" x-bind:title="viewer.name" x-text="viewer.initials"></span>
                </template>
                <span class="ps-2.5 text-xs font-medium text-ink-2" x-text="extraLabel"></span>
            </div>
            <div class="sr-only" role="status" aria-live="polite"><span x-text="description"></span></div>
        </div>
    @endif

    {{-- Abaixo de 2xl as ações ficam sempre na própria linha: o nome tem a largura toda e a altura não muda. Em 2xl+ ficam na linha do nome, para não pularem quando os Detalhes abrem ao lado. --}}
    <div class="ms-auto flex flex-wrap items-center justify-end gap-2 max-2xl:basis-full 2xl:shrink-0">
        <flux:button size="sm" variant="subtle" icon="view-columns" class="2xl:hidden" x-on:click="sheet = true" aria-controls="ticket-details">Detalhes</flux:button>
        <flux:button size="sm" variant="subtle" icon="view-columns" class="max-2xl:hidden" x-on:click="toggle()" aria-controls="ticket-details" x-bind:aria-pressed="details.toString()" x-bind:aria-label="details ? 'Recolher detalhes' : 'Mostrar detalhes'" />

        @if ($canTransfer)
            <flux:button data-testid="header-transfer" size="sm" icon="arrows-right-left" wire:click="openPanel('transfer')">Transferir</flux:button>
        @endif

        {{-- Ações menos frequentes num menu, só para quem pode encerrar: "Não fecha sozinho" (com a rotina ligada) e "Silenciar alarme" (com o SLA estourado, ou já silenciado, para poder religar). --}}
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
                        <flux:menu.item icon="bell-slash" :icon-trailing="$slaMuted ? 'check' : null" wire:click="toggleSlaAlarm({{ $slaMuted ? 'false' : 'true' }})">Silenciar alarme
                            @if ($slaMuted)
                                <span class="sr-only">(ligado)</span>
                            @endif
                        </flux:menu.item>
                    @endif
                </flux:menu>
            </flux:dropdown>
        @endif

        @if ($canClose)
            {{-- Um primário só: Encerrar é o primário de quem é a dona da conversa; para os outros, o primário é o Assumir da barra do compositor. --}}
            <flux:button size="sm" :variant="$isOwner ? 'primary' : 'outline'" class="ms-3" wire:click="openPanel('close')">Encerrar</flux:button>
        @endif
    </div>
</header>
