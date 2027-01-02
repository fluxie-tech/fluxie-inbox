{{-- Card da fila (com `$closedCard`, o da aba Encerradas: só avatar, nome, hora, estado, protocolo e motivo; nada de setor, espera ou não lidas, para não ler relações que a aba não carrega). Recebe `$item` e `$compact`. Etiquetas e canal ficam nos Detalhes da conversa. O destaque do card aberto é do navegador (`aria-current`, store `openTicket`), não do servidor. --}}
@php
    $closedCard = $closedCard ?? false;
    $inBot = $item->status === \App\Enums\TicketStatus::PENDENTE;
    // O estado da espera, sempre em texto (a cor e o ícone só reforçam). Na Automação ninguém espera a equipe.
    $waitState = $inBot ? 'automacao' : ($item->waiting_since === null ? 'respondido' : ($item->slaState() ?? 'ok'));
    $waitText = ['ok' => 'Esperando', 'perto' => 'Vence logo', 'estourou' => 'Atrasada', 'respondido' => 'Respondido', 'automacao' => 'Na automação'][$waitState];
    // De quem é a vez, pelo responsável e não pelo nome do status. Quem olha é "você"; de colega, só o primeiro nome (o inteiro vai no nome do botão).
    $assigneeName = $closedCard ? '' : trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $item->assignee?->name));
    $owner = match (true) {
        $inBot => 'Sem ação sua agora',
        $item->assigned_user_id === null => 'Para assumir',
        $item->assigned_user_id === auth()->id() => 'Com você',
        default => 'Com '.$assigneeName,
    };
    $sector = $closedCard || $inBot ? null : $item->sector?->name;
    $ownerLine = implode(' · ', array_filter([$owner === 'Com '.$assigneeName ? 'Com '.explode(' ', $assigneeName)[0] : $owner, $sector]));
    // O visto do usuário zera este selo ao abrir: o navegador o esconde no clique (`openTicket.open` põe `data-read`; o próximo redesenho da Fila apaga o atributo).
    // O `content-visibility: auto` do card tira o conteúdo dele da árvore de acessibilidade enquanto está fora da tela: o nome do botão não pode depender dos filhos.
    // Os minutos ficam fora do nome: ele é escrito uma vez, e o número andaria só na tela.
    $cardLabel = implode(', ', array_filter([$item->contact->label(), ...($closedCard ? ['encerrada'] : [mb_lcfirst($waitText), mb_lcfirst($owner), $sector])]));
    $autoClosed = $closedCard && $item->closeReason === null && $item->closed_reason?->saysClosed();
    $unreadCount = $closedCard ? 0 : (int) $item->getAttribute('unread');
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
                <x-status-badge :status="$item->status" data-testid="card-status">{{ $autoClosed ? $item->closed_reason->screenLabel() : $item->status->label() }}</x-status-badge>
                <span data-testid="card-protocol" class="shrink-0 font-mono text-xs text-ink-3">{{ $item->protocol }}</span>
                @unless ($autoClosed)
                    <span class="truncate">{{ $item->closeReason?->name ?? $item->closed_reason?->screenLabel() }}</span>
                @endunless
            </span>
        </span>
    @else
        @php
            $unread = (int) $item->getAttribute('unread');
            $waitIcon = ['ok' => 'clock', 'perto' => 'clock', 'estourou' => 'exclamation-triangle', 'respondido' => 'check', 'automacao' => 'cpu-chip'][$waitState];
        @endphp
        <span class="shrink-0 self-center">
            @include('livewire.inbox.queue-avatar')
        </span>

        <span class="min-w-0 flex-1">
            <span class="flex items-baseline justify-between gap-2" @if ($compact) data-compact-row @endif>
                {{-- Negrito só com mensagem não lida, como no e-mail: a não lida salta sem depender só do selo. --}}
                <span data-testid="card-name" class="min-w-0 flex-1 truncate text-sm {{ $unread > 0 ? 'font-semibold' : 'font-medium' }} text-ink" title="{{ $item->contact->label() }}">{{ $item->contact->label() }}</span>
                {{-- Compacto: o "digitando…" toma o lugar da hora enquanto durar; o selo de não lidas nunca some (regra #173), nem o cadeado e o alarme silenciado (sem linha 3, eles ficam ao lado do tempo). No confortável as não lidas ficam na linha da prévia e os dois sinais na linha 3. --}}
                @if ($compact)
                    <span data-testid="card-typing" wire:key="card-typing-{{ $item->id }}" x-cloak x-show="$store.clientPresence.label({{ $item->id }})" x-text="$store.clientPresence.label({{ $item->id }})" class="shrink-0 text-xs font-medium italic text-accent-content"></span>
                    @if ($item->auto_close_paused_at)
                        <x-keep-open-lock class="self-center" />
                    @endif
                    @if ($item->isSlaAlarmMuted())
                        <x-sla-alarm-muted class="self-center" />
                    @endif
                @endif
                {{-- Estado e espera: "Atrasada · 40 min"; o número sobe no navegador. Respondido e Na automação não contam tempo. --}}
                <span data-testid="card-time" wire:key="card-time-{{ $item->id }}" @if ($compact) x-show="! $store.clientPresence.label({{ $item->id }})" @endif class="queue-wait queue-wait--{{ $waitState }}"><flux:icon :icon="$waitIcon" variant="micro" class="size-3" aria-hidden="true" />@if (in_array($waitState, ['respondido', 'automacao'], true)){{ $waitText }}@else<span wire:key="card-wait-{{ $item->id }}-{{ $item->waiting_since->timestamp }}" x-data="relativeTime('{{ $item->waiting_since->toIso8601String() }}')">{{ $waitText }} · <span x-text="label">{{ \App\Support\WaitLabel::narrow($item->waiting_since, now()) }}</span></span>@endif</span>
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

                {{-- Linha 3: de quem é a vez e o setor ("Com você · Financeiro"), e os sinais de não fechar sozinho e de alarme silenciado. --}}
                <span class="mt-0.5 flex min-w-0 items-center gap-1.5">
                    <span data-testid="card-owner" class="min-w-0 flex-1 truncate text-xs text-ink-3" title="{{ $ownerLine }}">{{ $ownerLine }}</span>
                    @if ($item->auto_close_paused_at)
                        <x-keep-open-lock />
                    @endif
                    @if ($item->isSlaAlarmMuted())
                        <x-sla-alarm-muted />
                    @endif
                </span>
            @endunless
        </span>
    @endif
</button>
