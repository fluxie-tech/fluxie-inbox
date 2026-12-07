{{-- Card da fila (com `$closedCard`, o da aba Encerrados: só avatar, nome, hora, estado, protocolo e motivo; nada de canal, etiquetas, setor, SLA ou não lidas, para não ler relações que a aba não carrega): usado nas seções e no grupo recolhido "Na automação". Recebe `$item` e as variáveis da Fila (`$compact`, `$showSector`, `$showChannel`, `$tab`). O destaque do card aberto é do navegador (`aria-current`, store `openTicket`), não do servidor. --}}
@php
    $closedCard = $closedCard ?? false;
    // O visto do usuário zera este selo ao abrir: o navegador o esconde no clique (`data-read`, posto à mão para o próximo redesenho da Fila apagá-lo).
    $seenOnOpen = ! $closedCard && (int) $item->getAttribute('unread') > 0 && $item->isMineOrUnassigned(auth()->user());
@endphp
<button
    type="button"
    wire:click="$parent.select({{ $item->id }})"
    x-on:click="$store.openTicket.set({{ $item->id }}); $el.hasAttribute('data-seen-on-open') && $el.setAttribute('data-read', '')"
    x-bind:aria-current="$store.openTicket.is({{ $item->id }})"
    wire:key="{{ $closedCard ? 'closed-' : 'ticket-' }}{{ $item->id }}"
    {{ new \Illuminate\View\ComponentAttributeBag($closedCard ? ['data-card' => 'closed'] : ['wire:transition' => 'card-'.$item->id] + ($seenOnOpen ? ['data-seen-on-open' => ''] : [])) }}
    class="queue-card{{ $compact ? ' queue-card--compact' : '' }}"
>
    @if ($closedCard)
        <span class="shrink-0 self-center">
            @include('livewire.inbox.queue-avatar')
        </span>

        <span class="min-w-0 flex-1">
            <span class="flex items-baseline justify-between gap-2">
                <span data-testid="closed-card-name" class="min-w-0 flex-1 truncate text-sm font-semibold text-ink">{{ $item->contact->label() }}</span>
                <span data-testid="closed-card-time" class="shrink-0 whitespace-nowrap tabular-nums text-xs text-ink-3">{{ $item->closed_at?->timezone(config('app.display_timezone'))->format('d/m H:i') }}</span>
            </span>
            <span class="mt-1 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-xs text-ink-2">
                <x-status-badge :status="$item->status" data-testid="card-status" />
                <span data-testid="card-protocol" class="shrink-0 font-mono text-xs text-ink-3">{{ $item->protocol }}</span>
                <span class="truncate">{{ $item->closeReason?->name ?? $item->closed_reason?->label() }}</span>
            </span>
        </span>
    @else
        @php
            $sla = $item->slaState();
            $chips = \App\Models\Tag::sortedByName($item->contact->tags)->concat(\App\Models\Tag::sortedByName($item->tags))->values();
            $maxChips = 6;
            $chipsShown = $chips->take($maxChips);
            $chipsRest = $chips->slice($maxChips);
            $hasMeta = $showChannel;
            $at = $item->waiting_since ?? $item->last_inbound_at ?? $item->opened_at;
            $unread = (int) $item->getAttribute('unread');
            $showSectorChip = $showSector && $item->sector;
            $showAssignee = $item->assignee && $tab !== 'meus';
            // O tempo de espera é o único sinal de SLA no card (sem ponto no avatar): vermelho só para estourado, âmbar para perto (DESIGN.md).
            $timeTone = match ($sla) { 'estourou' => 'font-semibold text-danger', 'perto' => 'font-medium text-warn', default => 'queue-time' };
        @endphp
        <span class="relative shrink-0 self-center">
            @include('livewire.inbox.queue-avatar')
            <span data-testid="card-channel-icon" class="absolute -end-1 -bottom-1 grid size-4 place-items-center rounded-full bg-surface text-ink-2 ring-2 ring-surface">
                <svg viewBox="0 0 24 24" class="size-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item->channel->kind->icon() !!}</svg>
                <span class="sr-only">{{ $item->channel->kind->label() }}</span>
            </span>
        </span>

        <span class="min-w-0 flex-1">
            <span class="flex items-baseline justify-between gap-2">
                <span class="min-w-0 flex-1 truncate text-sm font-semibold text-ink" title="{{ $item->contact->label() }}">{{ $item->contact->label() }}</span>
                @if ($compact)
                    {{-- Compacto: o "digitando…" toma o lugar da hora enquanto durar; o selo de não lidas nunca some (regra #173). --}}
                    <span data-testid="card-typing" wire:key="card-typing-{{ $item->id }}" x-cloak x-show="$store.clientPresence.label({{ $item->id }})" x-text="$store.clientPresence.label({{ $item->id }})" class="shrink-0 text-xs font-medium text-accent-content"></span>
                    @if ($item->auto_close_paused_at)
                        <x-keep-open-lock class="self-center" />
                    @endif
                    @if ($item->isSlaAlarmMuted())
                        <x-sla-alarm-muted class="self-center" />
                    @endif
                    @if ($sla)<span data-testid="card-sla" class="sr-only">{{ $sla === 'estourou' ? 'SLA estourado' : 'Perto de estourar' }}</span>@endif
                    <span data-testid="card-time" wire:key="card-time-{{ $item->id }}" @if ($sla) title="{{ $sla === 'estourou' ? 'SLA estourado' : 'Perto de estourar' }}" @endif x-show="! $store.clientPresence.label({{ $item->id }})" x-data="relativeTime('{{ $at->toIso8601String() }}', 'narrow')" x-text="label" class="shrink-0 tabular-nums text-xs {{ $timeTone }}">{{ \App\Support\WaitLabel::narrow($at, now()) }}</span>
                    @if ($unread > 0)
                        <x-unread-badge :count="$unread" />
                    @endif
                @else
                    @if ($item->auto_close_paused_at)
                        <x-keep-open-lock class="self-center" />
                    @endif
                    @if ($item->isSlaAlarmMuted())
                        <x-sla-alarm-muted class="self-center" />
                    @endif
                    @if ($sla)<span data-testid="card-sla" class="sr-only">{{ $sla === 'estourou' ? 'SLA estourado' : 'Perto de estourar' }}</span>@endif
                    <span data-testid="card-time" wire:key="card-time-{{ $item->id }}" @if ($sla) title="{{ $sla === 'estourou' ? 'SLA estourado' : 'Perto de estourar' }}" @endif x-data="relativeTime('{{ $at->toIso8601String() }}', 'narrow')" x-text="label" class="shrink-0 tabular-nums text-xs {{ $timeTone }}">{{ \App\Support\WaitLabel::narrow($at, now()) }}</span>
                @endif
            </span>
            @if ($chips->isNotEmpty() || $showSectorChip)
                <span class="mt-0.5 flex min-w-0 flex-wrap items-center gap-x-1 gap-y-0.5">
                    @if ($showSectorChip)
                        <span data-testid="card-sector" class="max-w-24 truncate rounded bg-canvas px-1.5 py-0.5 text-xs text-ink-2">{{ $item->sector->name }}</span>
                    @endif
                    @foreach ($chipsShown as $tag)
                        <x-tag-chip :tag="$tag" :conversation="$tag->scope === \App\Enums\TagScope::CONVERSA" :data-testid="$tag->scope === \App\Enums\TagScope::CONTATO ? 'card-chip-contact' : 'card-chip-ticket'" />
                    @endforeach
                    @if ($chipsRest->isNotEmpty())
                        <span data-testid="card-tags-more" class="shrink-0 text-xs text-ink-3"><span aria-hidden="true" title="{{ $chipsRest->pluck('name')->join(', ') }}">+{{ $chipsRest->count() }}</span><span class="sr-only">mais etiquetas: {{ $chipsRest->pluck('name')->join(', ') }}</span></span>
                    @endif
                </span>
            @endif
            @unless ($compact)
                <span data-testid="card-preview" class="mt-0.5 flex min-w-0 items-center gap-2 text-xs text-ink-2">
                    <span class="min-w-0 flex-1 truncate">
                        <span x-cloak x-show="$store.clientPresence.label({{ $item->id }})" x-text="$store.clientPresence.label({{ $item->id }})" class="font-medium text-accent-content"></span>
                        <span x-show="! $store.clientPresence.label({{ $item->id }})">@if (filled($item->preview)){{ \App\Support\WhatsAppText::html((string) $item->preview) }}@else<span data-testid="card-preview-empty" class="text-ink-3">Sem mensagens ainda</span>@endif</span>
                    </span>
                    @if ($unread > 0)
                        <x-unread-badge :count="$unread" />
                    @endif
                </span>
            @endunless
            @if ($hasMeta)
                <span data-testid="card-meta" class="mt-1 flex min-w-0 items-center gap-2 overflow-hidden text-xs text-ink-3">
                    @if ($showChannel)
                        <span class="truncate text-xs"><span>{{ $item->channel->name }}</span> · <span class="tabular-nums">{{ $item->channel->phoneLabel() ?? 'sem número' }}</span></span>
                    @endif
                </span>
            @endif
            {{-- O estado já está no rótulo fixo da seção: aqui fica só para o leitor de tela, que lê o card como um botão só. --}}
            <span data-testid="card-status" class="sr-only">{{ $item->status->label() }}</span>
            @if ($showAssignee)
                @php
                    $fullName = trim((string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $item->assignee->name));
                @endphp
                {{-- Só o primeiro nome do atendente; a linha não quebra e o nome encolhe com reticências. --}}
                <span class="mt-1 flex min-w-0 items-center">
                    <span class="sr-only">Atendente: {{ $fullName }}</span>
                    <span data-testid="card-assignee-name" aria-hidden="true" title="{{ $fullName }}" class="min-w-0 truncate text-xs text-ink-2">{{ preg_split('/[\s\x{00A0}]+/u', $fullName)[0] ?: $fullName }}</span>
                </span>
            @endif
        </span>
    @endif
</button>
