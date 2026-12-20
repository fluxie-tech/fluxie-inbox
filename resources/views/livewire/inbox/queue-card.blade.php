{{-- Card da fila (com `$closedCard`, o da aba Encerrados: só avatar, nome, hora, estado, protocolo e motivo; nada de canal, etiquetas, setor, SLA ou não lidas, para não ler relações que a aba não carrega): usado nas seções e no grupo recolhido "Na automação". Recebe `$item` e as variáveis da Fila (`$compact`, `$showSector`, `$showChannel`, `$tab`). O destaque do card aberto é do navegador (`aria-current`, store `openTicket`), não do servidor. --}}
@php
    $closedCard = $closedCard ?? false;
    // O visto do usuário zera este selo ao abrir: o navegador o esconde no clique (`openTicket.open` põe `data-read`; o próximo redesenho da Fila apaga o atributo).
    // O `content-visibility: auto` do card tira o conteúdo dele da árvore de acessibilidade enquanto está fora da tela: o nome do botão não pode depender dos filhos.
    $cardLabel = $item->contact->label().', '.mb_strtolower($item->status->label());
    $unreadCount = $closedCard ? 0 : (int) $item->getAttribute('unread');
    $slaNow = $closedCard || $item->status === \App\Enums\TicketStatus::PENDENTE || $item->waiting_since === null ? null : $item->slaState();
    $cardLabel .= match ($slaNow) { 'estourou' => ', SLA estourado', 'perto' => ', perto de estourar o SLA', default => '' };
    $cardLabel .= $unreadCount > 0 ? ', '.$unreadCount.' '.($unreadCount === 1 ? 'mensagem não lida' : 'mensagens não lidas') : '';
    $seenOnOpen = ! $closedCard && (int) $item->getAttribute('unread') > 0 && $item->isMineOrUnassigned(auth()->user());
@endphp
<button
    type="button"
    aria-label="{{ $cardLabel }}"
    wire:click="$parent.select({{ $item->id }})"
    x-on:click="$store.openTicket.open({{ $item->id }}, $el)"
    x-bind:aria-current="$store.openTicket.is({{ $item->id }})"
    wire:key="{{ $closedCard ? 'closed-' : 'ticket-' }}{{ $item->id }}"
    {{ new \Illuminate\View\ComponentAttributeBag($closedCard ? ['data-card' => 'closed'] : ($seenOnOpen ? ['data-seen-on-open' => ''] : [])) }}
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
            $chips = \App\Support\TagList::sortedByName($item->contact->tags)->concat(\App\Support\TagList::sortedByName($item->tags))->values();
            $maxChips = 2;
            $chipsShown = $chips->take($maxChips);
            $chipsRest = $chips->slice($maxChips);
            // Na Automação (pendente) ninguém espera a equipe: o tempo é o da última mensagem do cliente, sem cor de SLA; sem mensagem, não há tempo.
            $inBot = $item->status === \App\Enums\TicketStatus::PENDENTE;
            $at = $inBot ? $item->last_inbound_at : ($item->waiting_since ?? $item->last_inbound_at ?? $item->opened_at);
            $unread = (int) $item->getAttribute('unread');
            $showSectorChip = $showSector && $item->sector;
            $showAssignee = $item->assignee && $tab !== 'meus';
            $assigneeName = trim((string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', (string) $item->assignee?->name));
            $assigneeIsMe = (int) $item->assigned_user_id === (int) auth()->id();
            $assigneeLabel = $assigneeIsMe ? 'Você' : (preg_split('/[\s\x{00A0}]+/u', $assigneeName)[0] ?: $assigneeName);
            // O tempo de espera é o único sinal de SLA no card, em 4 estados (ok, perto, estourou, respondido), cada um com número ou texto e ícone: a cor nunca fica sozinha.
            $waitState = $inBot ? 'automacao' : ($item->waiting_since === null ? 'respondido' : ($sla ?? 'ok'));
            $waitIcon = ['ok' => 'clock', 'perto' => 'clock', 'estourou' => 'exclamation-triangle', 'respondido' => 'check', 'automacao' => 'clock'][$waitState];
            $waitSrState = ['perto' => 'Perto de estourar · ', 'estourou' => 'SLA estourado · ', 'automacao' => 'Última mensagem do cliente há '][$waitState] ?? '';
            $waitSrSuffix = $waitState === 'automacao' ? '' : ' de espera';
            $waitLabel = $at === null ? '' : \App\Support\WaitLabel::narrow($at, now());
        @endphp
        <span class="relative shrink-0 self-center">
            @include('livewire.inbox.queue-avatar')
            {{-- O canal no avatar só com mais de um canal (`$showChannel`): com um só, não diz nada. --}}
            @if ($showChannel)
                <span data-testid="card-channel-icon" class="absolute -end-1 -bottom-1 grid size-4 place-items-center rounded-full bg-surface text-ink-2 ring-2 ring-surface">
                    <svg viewBox="0 0 24 24" class="size-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item->channel->kind->icon() !!}</svg>
                    <span class="sr-only">{{ $item->channel->kind->label() }}</span>
                </span>
            @endif
        </span>

        <span class="min-w-0 flex-1">
            <span class="flex items-baseline justify-between gap-2">
                {{-- Negrito só com mensagem não lida, como no e-mail: a não lida salta sem depender só do selo. --}}
                <span data-testid="card-name" class="min-w-0 flex-1 truncate text-sm {{ $unread > 0 ? 'font-semibold' : 'font-medium' }} text-ink" title="{{ $item->contact->label() }}">{{ $item->contact->label() }}</span>
                {{-- Compacto: o "digitando…" toma o lugar da hora enquanto durar; o selo de não lidas nunca some (regra #173), nem o cadeado e o alarme silenciado (sem linha 3, eles ficam ao lado do tempo). No confortável as não lidas ficam na linha da prévia e os dois sinais na linha 3. --}}
                @if ($compact)
                    <span data-testid="card-typing" wire:key="card-typing-{{ $item->id }}" x-cloak x-show="$store.clientPresence.label({{ $item->id }})" x-text="$store.clientPresence.label({{ $item->id }})" class="shrink-0 text-xs font-medium italic text-accent-content"></span>
                    @if ($inBot)
                        {{-- A busca mistura tickets da Automação com os demais: sem a linha 3, o selo pequeno é a pista. --}}
                        <span data-testid="card-status" class="shrink-0 self-center rounded-xs bg-bot-soft px-1.5 text-xs text-bot">{{ $item->status->label() }}</span>
                    @endif
                    @if ($item->auto_close_paused_at)
                        <x-keep-open-lock class="self-center" />
                    @endif
                    @if ($item->isSlaAlarmMuted())
                        <x-sla-alarm-muted class="self-center" />
                    @endif
                @endif
                {{-- Para o leitor de tela o texto acompanha o estado ("SLA estourado · 42 min de espera"); o número sobe no navegador, junto com o visível. Respondido não conta tempo. --}}
                @if ($inBot && $at === null)
                    {{-- Na Automação, sem mensagem do cliente: nada a contar. --}}
                @elseif ($waitState === 'respondido')
                    <span data-testid="card-time" wire:key="card-time-{{ $item->id }}" @if ($compact) x-show="! $store.clientPresence.label({{ $item->id }})" @endif class="queue-wait queue-wait--respondido"><flux:icon :icon="$waitIcon" variant="micro" class="size-3" aria-hidden="true" />respondido</span>
                @else
                    <span data-testid="card-time" wire:key="card-time-{{ $item->id }}" @if ($compact) x-show="! $store.clientPresence.label({{ $item->id }})" @endif x-data="relativeTime('{{ $at->toIso8601String() }}')" class="queue-wait queue-wait--{{ $waitState }}"><flux:icon :icon="$waitIcon" variant="micro" class="size-3" aria-hidden="true" /><span aria-hidden="true" x-text="label">{{ $waitLabel }}</span><span class="sr-only">{{ $waitSrState }}<span x-text="label">{{ $waitLabel }}</span>{{ $waitSrSuffix }}</span></span>
                @endif
                @if ($compact && $unread > 0)
                    <x-unread-badge :count="$unread" />
                @endif
            </span>
            @unless ($compact)
                {{-- Linha 2: a prévia em 14 px; em `ink` quando há não lidas, em `ink-2` quando não há. --}}
                <span data-testid="card-preview" class="mt-0.5 flex min-w-0 items-center gap-2 text-sm {{ $unread > 0 ? 'text-ink' : 'text-ink-2' }}">
                    {{-- Rascunho guardado no navegador para esta conversa (resources/js/card-draft.js): toma o lugar da prévia, como nos apps de mensagem. --}}
                    <span class="min-w-0 flex-1 truncate" x-data="cardDraft({{ auth()->id() }}, {{ $item->id }})" x-on:draft-changed.window="refresh($event.detail)">
                        <span x-cloak x-show="$store.clientPresence.label({{ $item->id }})" x-text="$store.clientPresence.label({{ $item->id }})" class="font-medium italic text-accent-content"></span>
                        <span data-testid="card-draft" x-cloak x-show="hasDraft && ! $store.clientPresence.label({{ $item->id }})"><span class="font-medium text-accent-content">Rascunho:</span> <span x-text="draft"></span></span>
                        <span x-show="! hasDraft && ! $store.clientPresence.label({{ $item->id }})">@if (filled($item->preview)){{ \App\Support\WhatsAppText::html((string) $item->preview) }}@else<span data-testid="card-preview-empty" class="text-ink-3">Sem mensagens ainda</span>@endif</span>
                    </span>
                    @if ($unread > 0)
                        <x-unread-badge :count="$unread" />
                    @endif
                </span>

                {{-- Linha 3, sempre numa linha só: estado, setor, até 2 etiquetas e "+N", cadeado, alarme silenciado e, à direita, o responsável ("Você" quando é a pessoa). O que ainda não couber é cortado, nunca quebra a linha. --}}
                <span class="mt-1 flex min-w-0 flex-nowrap items-center gap-x-1.5 overflow-hidden">
                    <x-status-badge :status="$item->status" data-testid="card-status" icon-only-narrow :title="$item->status->label()" />
                    @if ($showSectorChip)
                        <span data-testid="card-sector" class="max-w-40 shrink-0 truncate rounded-xs bg-canvas px-1.5 py-0.5 text-xs text-ink-2">{{ $item->sector->name }}</span>
                    @endif
                    {{-- Pela largura do card: a partir de @md (448 px) duas etiquetas e "+N"; de @xs (320 px, o celular) uma e "+N"; abaixo, todas viram um "+N" (o selo de estado fica só no ícone). --}}
                    @php
                        $chipsFromSecond = $chips->slice(1);
                    @endphp
                    <span class="contents @max-xs:hidden">
                        @foreach ($chipsShown as $tag)
                            <x-tag-chip :tag="$tag" :conversation="$tag->scope === \App\Enums\TagScope::CONVERSA" :data-testid="$tag->scope === \App\Enums\TagScope::CONTATO ? 'card-chip-contact' : 'card-chip-ticket'" :class="$loop->first ? '' : '@max-md:hidden'" />
                        @endforeach
                        @if ($chipsRest->isNotEmpty())
                            <span data-testid="card-tags-more" class="shrink-0 text-xs text-ink-3 @max-md:hidden"><span aria-hidden="true" title="{{ $chipsRest->pluck('name')->join(', ') }}">+{{ $chipsRest->count() }}</span><span class="sr-only">mais etiquetas: {{ $chipsRest->pluck('name')->join(', ') }}</span></span>
                        @endif
                        @if ($chipsFromSecond->isNotEmpty())
                            <span class="shrink-0 text-xs text-ink-3 @md:hidden"><span aria-hidden="true" title="{{ $chipsFromSecond->pluck('name')->join(', ') }}">+{{ $chipsFromSecond->count() }}</span><span class="sr-only">mais etiquetas: {{ $chipsFromSecond->pluck('name')->join(', ') }}</span></span>
                        @endif
                    </span>
                    @if ($chips->isNotEmpty())
                        <span class="shrink-0 text-xs text-ink-3 @xs:hidden"><span aria-hidden="true" title="{{ $chips->pluck('name')->join(', ') }}">+{{ $chips->count() }}</span><span class="sr-only">etiquetas: {{ $chips->pluck('name')->join(', ') }}</span></span>
                    @endif
                    @if ($item->auto_close_paused_at)
                        <x-keep-open-lock />
                    @endif
                    @if ($item->isSlaAlarmMuted())
                        <x-sla-alarm-muted />
                    @endif
                    @if ($showAssignee)
                        {{-- Visível: ícone e só o primeiro nome (a linha não quebra e o nome encolhe com reticências); quem está olhando vê "Você". O leitor de tela ouve o nome inteiro. --}}
                        <span data-testid="card-assignee-name" class="ms-auto flex min-w-0 max-w-28 items-center gap-1 text-xs text-ink-2"><flux:icon.user variant="micro" class="size-3 shrink-0" aria-hidden="true" /><span class="truncate" aria-hidden="true">{{ $assigneeLabel }}</span><span class="sr-only">Atendente: {{ $assigneeIsMe ? 'você' : $assigneeName }}</span></span>
                    @endif
                </span>
            @elseif (! $inBot)
                <span data-testid="card-status" class="sr-only">{{ $item->status->label() }}</span>
            @endunless
            @if ($showChannel && ! $compact)
                <span data-testid="card-meta" class="mt-1 flex min-w-0 items-center gap-2 overflow-hidden text-xs text-ink-3">
                    <span class="truncate text-xs"><span>{{ $item->channel->name }}</span> · <span class="tabular-nums">{{ $item->channel->phoneLabel() ?? 'sem número' }}</span></span>
                </span>
            @endif
        </span>
    @endif
</button>
