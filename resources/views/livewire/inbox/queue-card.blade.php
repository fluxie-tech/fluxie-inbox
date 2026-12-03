{{-- Card da fila: usado nas seções e no grupo recolhido "Na automação". Recebe `$item` e as variáveis da Fila (`$compact`, `$ticketId`, `$showSector`, `$showChannel`, `$tab`). --}}
<button
    type="button"
    wire:click="select({{ $item->id }})"
    wire:key="ticket-{{ $item->id }}"
    wire:transition="card-{{ $item->id }}"
    class="flex w-full scroll-mt-9 items-start gap-3 px-4 {{ $compact ? 'py-2' : 'py-3' }} text-start hover:bg-muted {{ $ticketId === $item->id ? 'bg-muted' : '' }}"
>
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
        $timeTone = match ($sla) { 'estourou' => 'font-semibold text-danger', 'perto' => 'font-medium text-warn', default => $ticketId === $item->id ? 'text-ink-2' : 'text-ink-3' };
    @endphp
    <span class="relative shrink-0 self-center">
        <x-avatar :src="$item->contact->avatarUrl()" :name="$item->contact->label()" shape="round" size="lg" decorative />
        <span data-testid="card-channel-icon" class="absolute -end-1 -bottom-1 grid size-4 place-items-center rounded-full bg-surface text-ink-2 ring-2 ring-surface">
            <svg viewBox="0 0 24 24" class="size-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item->channel->kind->icon() !!}</svg>
            <span class="sr-only">{{ $item->channel->kind->label() }}</span>
        </span>
    </span>

    <span class="min-w-0 flex-1">
        <span class="flex items-baseline justify-between gap-2">
            <span class="min-w-0 flex-1 truncate text-sm font-semibold text-ink" title="{{ $item->contact->label() }}">{{ $item->contact->label() }}</span>
            {{-- Iniciais de quem está vendo esta conversa (resources/js/ticket-presence.js): o card assina o canal, mas não se anuncia. Pendente (automação) e encerrada ninguém atende: não assinam, para poupar a autorização do canal. --}}
            @if (in_array($item->status, [\App\Enums\TicketStatus::AGUARDANDO, \App\Enums\TicketStatus::EM_ATENDIMENTO], true))
            <span wire:key="card-viewers-{{ $item->id }}" data-presence-viewers="{{ $item->id }}" x-data="ticketViewers({{ $item->id }}, false)" x-cloak x-show="any" class="flex shrink-0 items-center -space-x-1">
                <template x-for="viewer in shown" x-bind:key="viewer.id">
                    <span aria-hidden="true" class="inline-flex size-5 items-center justify-center rounded-full border border-surface bg-accent-soft text-[9px] font-semibold text-accent-content" x-bind:title="viewer.name" x-text="viewer.initials"></span>
                </template>
                <span x-show="extraLabel" aria-hidden="true" class="ps-2 text-xs font-medium text-ink-2" x-text="extraLabel"></span>
                <span class="sr-only" x-text="description"></span>
            </span>
            @endif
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
</button>
