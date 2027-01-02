{{-- Cabeçalho da conversa aberta (nome, estado, espera e SLA, presença e ações). Recebe do componente `$ticket`, `$showChannel`, `$canClose` e `$canTransfer`; `$tz` vem do bloco PHP de `inbox.blade.php`. Assumir e "Assumir de <nome>" não ficam aqui: o lugar de pegar a conversa é a barra do compositor. --}}
@php
    $name = $ticket->contact->label();
    $closed = $ticket->status === \App\Enums\TicketStatus::ENCERRADO;
    $isOwner = $ticket->assigned_user_id === auth()->id();
    // Como no card da Fila, quem decide é o responsável: a aberta pelo celular da empresa fica em atendimento sem ninguém, e é para assumir.
    $badge = match (true) {
        $closed, $ticket->status === \App\Enums\TicketStatus::PENDENTE => $ticket->status,
        $ticket->assigned_user_id === null => \App\Enums\TicketStatus::AGUARDANDO,
        default => \App\Enums\TicketStatus::EM_ATENDIMENTO,
    };
    $waiting = ! $closed && $ticket->waiting_since !== null;
    $slaState = $waiting && $ticket->sla_due_at !== null ? $ticket->slaState() : null;
@endphp

{{-- Duas linhas: a de cima tem avatar, nome, estado e as ações à direita; a de baixo (`x-conversation-header-line`) tem protocolo, telefone, canal, setor, responsável e a espera. Em coluna estreita as ações descem para a linha de baixo do nome (`flex-wrap`), nunca para dentro dos dados da conversa.
     Abaixo de `lg` (celular e tablet) é uma barra de uma linha só: Voltar, avatar, nome com estado (tocar abre os detalhes), Encerrar (primário, só para a dona) e o menu ⋮ com Detalhes, Transferir, Encerrar e as ações do desktop; a linha de baixo fica com a espera e o protocolo (telefone, setor e responsável ficam nos detalhes). O que muda de lugar só abaixo de `lg` tem a cópia escondida com `hidden` (`max-lg:hidden`/`lg:hidden`), para o leitor de tela não ler duas vezes. --}}
{{-- Transferir e Encerrar (botões, menu ⋮ e folha) esperam o servidor abrir o painel: o cabeçalho esmaece depois de 100 ms (sem `aria-busy`: ele guarda regiões vivas, o SLA e quem está vendo, e o leitor de tela poderia segurar os avisos delas). --}}
<header wire:key="conversation-header" data-conversation-header class="border-b border-line bg-surface px-3 py-1.5 lg:px-4 lg:py-2" wire:loading.delay.shorter.class="opacity-60" wire:target="openPanel">
<div class="flex items-center gap-x-2 max-lg:flex-nowrap lg:flex-wrap lg:gap-x-3 lg:gap-y-1">
    <flux:button variant="subtle" size="sm" icon="arrow-left" class="lg:hidden" wire:click="deselect" aria-label="Voltar para a lista" />
    <x-avatar :src="$ticket->contact->avatarUrl()" :name="$name" shape="round" size="lg" decorative class="max-sm:hidden" />

    <div class="relative min-w-0 flex-1 basis-56 max-lg:grid max-lg:min-h-11 max-lg:basis-0 max-lg:grid-cols-[minmax(0,1fr)] max-lg:content-center">
        {{-- Tocar no nome abre os detalhes (abaixo de `lg`); o mesmo caminho está no menu ⋮, para quem usa teclado ou leitor de tela. --}}
        <button type="button" class="absolute inset-0 rounded-md lg:hidden" aria-label="Ver os detalhes de {{ $name }}" aria-controls="ticket-details" x-on:click="sheet = true"></button>
        {{-- Alvo do foco ao abrir a conversa no celular (open-ticket.js), não um controle: sem anel, que no toque parecia erro. --}}
        <div data-testid="header-title" tabindex="-1" class="focus-visible:outline-none flex flex-nowrap items-center gap-x-2 text-base font-semibold text-ink max-sm:flex-wrap max-sm:gap-y-0">
            <span class="max-w-full min-w-0 truncate max-sm:basis-full max-sm:leading-5" title="{{ $name }}">{{ $name }}</span>
            <x-status-badge :status="$badge" class="shrink-0" data-testid="header-status" />
            @if ($ticket->auto_close_paused_at)
                <x-keep-open-lock />
            @endif
        </div>
        {{-- O leitor de tela só anuncia o texto que muda numa região que já existia, e a chave por conversa evita anunciar a troca de ticket. O texto só muda quando o SLA muda de estado (perto, estourado); os minutos da espera ficam fora da região. --}}
        <div wire:key="header-sla-{{ $ticket->id }}" role="status" aria-live="polite" class="sr-only">{{ match ($slaState) { 'estourou' => 'Atrasada', 'perto' => 'Vence logo', default => '' } }}</div>
    </div>

    {{-- Iniciais de quem mais está vendo esta conversa (resources/js/ticket-presence.js); o key refaz o componente ao trocar de conversa. --}}
    @if ($ticket->status !== \App\Enums\TicketStatus::ENCERRADO)
        {{-- O invólucro (`contents`) e a região viva ficam sempre no DOM: o leitor de tela só anuncia o texto que muda numa região que já existia; o `x-show` fica no grupo visível. --}}
        <div wire:key="presence-viewers-{{ $ticket->id }}" data-presence-viewers="{{ $ticket->id }}" x-data="ticketViewers({{ $ticket->id }})" class="contents">
            <div x-cloak x-show="any" class="flex shrink-0 max-lg:hidden items-center -space-x-1.5" role="group" aria-label="Vendo esta conversa">
                <template x-for="viewer in shown" x-bind:key="viewer.id">
                    <span class="inline-flex size-6 items-center justify-center rounded-full border border-surface bg-accent-soft text-xs font-semibold text-accent-content" x-bind:title="viewer.name" x-text="viewer.initials"></span>
                </template>
                <span class="ps-2.5 text-xs font-medium text-ink-2" x-text="extraLabel"></span>
            </div>
            <div class="sr-only" role="status" aria-live="polite"><span x-text="description"></span></div>
        </div>
    @endif

    <div class="ms-auto flex shrink-0 items-center justify-end gap-2 lg:flex-wrap">
        <flux:button size="sm" variant="subtle" icon="view-columns" class="max-lg:hidden xl:hidden" x-on:click="sheet = true" aria-controls="ticket-details">Detalhes</flux:button>
        <flux:button size="sm" variant="subtle" icon="view-columns" class="max-xl:hidden" x-on:click="toggle()" aria-controls="ticket-details" x-bind:aria-pressed="details.toString()" aria-label="Detalhes" title="Detalhes" />

        @if ($canTransfer)
            <flux:button data-testid="header-transfer" size="sm" icon="arrows-right-left" class="max-lg:hidden" wire:click="openPanel('transfer')">Transferir</flux:button>
        @endif

        {{-- Ações menos frequentes num menu, só para quem pode encerrar: "Não fecha sozinho" (com a rotina ligada) e "Silenciar alarme" (com o SLA estourado, ou já silenciado, para poder religar). --}}
        @php
            $canPauseAutoClose = $canClose && \App\Settings\AutoCloseSettings::enabled();
            $slaMuted = $ticket->isSlaAlarmMuted();
            $canMuteSla = $canClose && ($slaMuted || $ticket->slaState() === 'estourou');
        @endphp
        {{-- O menu existe sempre abaixo de `lg` (tem Detalhes); no desktop só aparece se houver "Não fecha sozinho" ou "Silenciar alarme". --}}
        @php $menuDesktop = $canPauseAutoClose || $canMuteSla; @endphp
        <flux:dropdown position="bottom" align="end">
            <flux:button size="sm" square title="Mais ações" :class="$menuDesktop ? '' : 'lg:hidden'">
                <flux:icon.ellipsis-vertical variant="mini" class="lg:hidden" />
                <flux:icon.ellipsis-horizontal variant="mini" class="max-lg:hidden" />
                <span class="sr-only lg:hidden">Mais ações e detalhes</span>
                <span class="sr-only max-lg:hidden">Mais ações</span>
            </flux:button>

            <flux:menu data-testid="header-more-menu">
                <flux:menu.item icon="view-columns" class="lg:hidden" x-on:click="sheet = true" aria-controls="ticket-details">Detalhes</flux:menu.item>
                @if ($canTransfer)
                    <flux:menu.item icon="arrows-right-left" class="lg:hidden" wire:click="openPanel('transfer')">Transferir</flux:menu.item>
                @endif
                @if ($canClose)
                    <flux:menu.item icon="check-circle" class="lg:hidden" wire:click="openPanel('close')">Encerrar</flux:menu.item>
                @endif
                @if ($menuDesktop)
                    <flux:menu.separator class="lg:hidden" />
                @endif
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

        @if ($canClose)
            {{-- Um primário só: Encerrar é o primário de quem é a dona da conversa; para os outros, o primário é o Assumir da barra do compositor (e, abaixo de `lg`, o Encerrar deles fica só no menu ⋮). --}}
            <flux:button size="sm" :variant="$isOwner ? 'primary' : 'outline'" :class="$isOwner ? 'lg:ms-3 max-lg:order-first' : 'max-lg:hidden lg:ms-3'" :tooltip="$shortcuts ? 'Encerrar' : null" :tooltip:kbd="$shortcuts ? 'E' : null" :aria-keyshortcuts="$shortcuts ? 'E' : null" wire:click="openPanel('close')">Encerrar</flux:button>
        @endif
    </div>
</div>
    <x-conversation-header-line :ticket="$ticket" :tz="$tz" :show-channel="$showChannel" class="lg:mt-0.5 lg:ms-15">
        @if ($waiting)
            @php
                $waitIcon = $slaState === 'estourou' ? 'exclamation-triangle' : 'clock';
                $waitSr = match ($slaState) { 'estourou' => 'Atrasada · ', 'perto' => 'Vence logo · ', default => '' };
            @endphp
            {{-- Anda sozinho (`relativeTime`, o mesmo do card da fila); o estado do SLA tem ícone e texto para o leitor de tela, além da cor. A chave com o instante recria o relógio se a espera recomeçar. --}}
            <span wire:key="header-wait-{{ $ticket->waiting_since->timestamp }}" data-testid="header-wait" x-data="relativeTime('{{ $ticket->waiting_since->toIso8601String() }}')" class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap font-medium relative before:absolute before:end-[calc(100%+0.3125rem)] before:content-['·'] {{ $slaState === 'estourou' ? 'text-danger' : ($slaState === 'perto' ? 'text-warn' : 'text-ink-2') }}"><flux:icon :icon="$waitIcon" variant="micro" class="size-3" aria-hidden="true" /><span class="sr-only">{{ $waitSr }}</span><span>Espera <span x-text="label">{{ \App\Support\WaitLabel::narrow($ticket->waiting_since, now()) }}</span>{{ \App\Support\WaitLabel::slaSuffix($ticket->sla_due_at !== null ? \App\Settings\CompanySettings::slaMinutes() : null) }}</span></span>
        @endif
    </x-conversation-header-line>
</header>
