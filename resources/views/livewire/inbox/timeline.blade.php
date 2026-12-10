{{-- O laço da conversa, de quem inclui: `$timeline` (montado por ele), `$quoted` (wa_message_id => id das citadas com âncora), `$hasLead` (a página tem
     item antes dela: a primeira linha leva a folga de linha do meio) e `$resendOn` (o componente que responde ao Tentar de novo). --}}
@php
    $firstGap = ! ($hasLead ?? false);
@endphp

@foreach ($timeline as $row)
    @if ($row->kind === 'day')
        <div wire:key="day-{{ $row->dayLabel }}" data-testid="day-separator" role="separator" class="flex items-center gap-2.5 py-1 text-xs text-ink-2 {{ $loop->first && $firstGap ? '' : 'mt-2' }}">
            <span class="h-px flex-1 bg-ink-3/40"></span>
            <span>{{ $row->dayLabel }}</span>
            <span class="h-px flex-1 bg-ink-3/40"></span>
        </div>
        @continue
    @endif

    @if ($row->kind === 'event')
        {{-- Evento de sistema: linha central de 12 px em ink-3, com ícone micro e a hora (02-componentes.md). A chave segue o id do evento. --}}
        <div wire:key="event-{{ $row->item->id }}" data-testid="event-line" class="flex items-center justify-center gap-1.5 px-3 py-1 text-center text-xs text-ink-3 {{ $loop->first && $firstGap ? '' : 'mt-2' }}">
            <flux:icon.arrow-path-rounded-square variant="micro" class="size-3 shrink-0" aria-hidden="true" />
            <span>{{ $row->sentence }}</span>
            <time class="tabular-nums" datetime="{{ $row->item->created_at->toIso8601String() }}">{{ $row->item->created_at->timezone($tz)->format('H:i') }}</time>
        </div>
        @continue
    @endif

    @if ($row->kind === 'note')
        @include('livewire.inbox.note', ['note' => $row->item, 'first' => $loop->first && $firstGap, 'isNew' => $row->item->id > ($highlightNotesAfter ?? PHP_INT_MAX) && $row->item->created_at >= ($highlightNotesSince ?? now()->addYear()) && $row->item->user_id !== auth()->id()])
        @continue
    @endif

    @php
        [$message, $v] = [$row->item, $row->view];
    @endphp

    <div wire:key="message-{{ $message->id }}" @if (($animate ?? false) && $recentIds->contains($message->id)) wire:transition="message-{{ $message->id }}" @endif id="message-{{ $message->id }}" @class(['msg-row', 'msg-row--out' => $v->out, 'msg-row--react' => $message->reactions->isNotEmpty() && ! $v->sticker, 'msg-row--cont' => $row->continues, 'msg-row--first' => ! $row->continues && $loop->first && $firstGap])>
        {{-- Folga igual dos dois lados (px-3). Com mouse o menu e a reação são os botões flutuantes da conversa, que seguem o mouse; o botão mínimo da bolha só aparece no foco do teclado. Só no toque (sem hover) o botão mínimo fica sempre visível e pe-9 reserva o espaço dele. --}}
        <div data-bubble @class(['bubble', 'bubble--sticker' => $v->sticker, 'bubble--tail' => $v->tail, 'bubble--out' => $v->out, 'bubble--bot' => ! $v->sticker && ! $v->outside && $message->origin === \App\Enums\MessageOrigin::BOT, 'bubble--outside' => ! $v->sticker && $v->outside, 'bubble--menu' => $v->hasMenu && ! $v->sticker]) @if ($v->tail) data-tail @endif @if ($v->sticker) data-testid="sticker-standalone" @endif @if ($row->continues) data-continues="1" @endif @if ($v->hasMenu) data-message-menu="{{ $message->id }}" tabindex="-1" @if ($v->menuOverMedia) data-over-media @endif @if ($v->canReact) data-react @endif @if ($v->hasText) data-body="{{ $message->body }}" @endif @if ($v->hasMenu && $v->hasText) data-note @endif @if ($v->canEdit) data-edit @endif @if ($v->canRevoke) data-revoke @endif @if ($v->out) data-out @endif data-sent="{{ $message->sent_at->timezone($tz)->format('d/m H:i') }}" @if ($v->out && $message->delivered_at) data-delivered="{{ $message->delivered_at->timezone($tz)->format('d/m H:i') }}" @endif @if ($v->out && $message->read_at) data-read="{{ $message->read_at->timezone($tz)->format('d/m H:i') }}" @endif @endif>
            @if ($v->hasMenu)
                {{-- O único botão nativo da bolha, o primeiro filho (chave `mb-`: nada se insere antes dele e o foco e o `aria-expanded` sobrevivem ao morph). Invisível até o foco; o ícone vem do CSS. O menu é o único da raiz e lê os `data-*` desta bolha. --}}
                <button type="button" wire:key="mb-{{ $message->id }}" wire:ignore.self data-menu-button class="bubble-menu" aria-haspopup="menu" aria-label="Ações da mensagem"></button>
            @endif

            {{-- Figurinha solta: nome e imagem a 4 px (`gap-1`); os 12 px do `.bubble--sticker` (`gap: .75rem`) ficam só entre a imagem e a pílula da hora. --}}
            @if ($v->sticker)
                <div class="flex flex-col gap-1 {{ $v->out ? 'items-end' : 'items-start' }}">
            @endif

            @if ($row->author)
                <p data-testid="author-line" class="px-1.5 pt-[3px] text-xs font-semibold text-ink">{{ $row->author }}</p>
            @endif

            @if ($message->origin === \App\Enums\MessageOrigin::BOT)
                <div class="px-1.5 py-[3px]">
                    <p class="mb-0.5 flex items-center gap-1 text-xs font-semibold text-bot"><flux:icon.cpu-chip variant="micro" class="size-3.5" aria-hidden="true" />Automação</p>
                </div>
            @endif

            @if ($v->outside)
                <div class="px-1.5 py-[3px]">
                    <p class="flex items-center gap-1 text-xs text-ink-2"><flux:icon.device-phone-mobile class="size-3.5" />Pelo celular da empresa</p>
                </div>
            @endif

            @if ($message->quoted_snapshot)
                <button type="button" data-quote-target="{{ $quoted[$message->quoted_wa_message_id] ?? '' }}" class="block w-full rounded-md border-s-[3px] border-quote bg-black/6 dark:bg-black/22 ps-2 pe-1.5 py-1 text-start text-xs">
                    @include('livewire.inbox.quote-preview', ['quote' => $message->quoted_snapshot, 'variant' => 'bubble'])
                </button>
            @endif

            @if ($message->revoked_at)
                <div class="px-1.5 py-[3px]">
                    <p data-testid="revoked-notice" class="flex items-center gap-1 text-sm text-ink-2 italic"><flux:icon.no-symbol class="size-4" />{{ $v->out ? ($message->origin === \App\Enums\MessageOrigin::PAINEL ? 'Mensagem apagada pelo atendente' : 'Mensagem apagada no celular') : 'Mensagem apagada pelo cliente' }}</p>
                </div>
            @endif

            @if ($v->mediaKind !== 'none')
                <div wire:key="media-{{ $message->id }}" class="contents">
                    @include('livewire.inbox.media', ['message' => $message])
                </div>
            @endif

            @if ($v->sticker)
                </div>
            @endif

            @if ($v->hasText)
                <div class="flow-root px-1.5 py-[3px]">
                    <p @if ($v->canEdit) x-show="editingId !== {{ $message->id }}" @endif class="break-words whitespace-pre-wrap">{{ \App\Support\WhatsAppText::html($message->body) }}@if ($v->timeMode === 'inline')@include('livewire.inbox.message-time', ['mode' => 'inline'])@endif</p>
                    @if ($v->canEdit)
                        <div x-cloak x-show="editingId === {{ $message->id }}" class="space-y-1">
                            <textarea x-model="editText" x-on:input="clearNotice()" rows="3" maxlength="4096" class="w-full rounded-md border border-line bg-surface px-2 py-1 text-sm" aria-label="Novo texto da mensagem"></textarea>
                            <p role="status" aria-live="polite" x-text="editNotice" class="text-xs text-danger empty:hidden"></p>
                            <div class="flex justify-end gap-2 text-xs">
                                <button type="button" class="bubble-action" x-on:click="cancelEdit()">Cancelar</button>
                                <button type="button" class="bubble-action bubble-action--primary" x-on:click="saveEdit()">Salvar</button>
                            </div>
                        </div>
                    @endif
                </div>
            @elseif ($message->body === '' && ! $message->hasMedia() && $message->type !== 'view_once')
                <div class="px-1.5 py-[3px]">
                    <p class="break-words whitespace-pre-wrap">[{{ $message->type }}]</p>
                </div>
            @endif

            @if ($message->edits->isNotEmpty())
                {{-- Recolhido até o "editada ·" da hora abrir; o texto anterior fica no HTML. --}}
                <div id="before-{{ $message->id }}" x-cloak x-show="isBefore({{ $message->id }})" class="px-1.5 py-[3px]">
                    <div class="space-y-0.5 border-l-2 border-line pl-2 text-xs text-ink-2">
                        @foreach ($message->edits as $edit)
                            <p class="break-words whitespace-pre-wrap"><span class="font-semibold">Antes:</span> {{ $edit->previous_body }}</p>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($message->reactions->isNotEmpty() && ! $v->sticker)
                @include('livewire.inbox.reactions')
            @endif

            @if ($message->failure_reason)
                <div class="px-1.5 py-[3px]">
                    <p class="text-xs text-danger">{{ $message->failure_reason }}</p>
                </div>
            @endif

            @if (! $readonly && $message->delivery_status === \App\Enums\DeliveryStatus::QUEUED)
                <div class="px-1.5 py-[3px]">
                    <p class="text-xs text-warn">Aguardando o WhatsApp reconectar. A mensagem sai sozinha quando a conexão voltar.</p>
                </div>
            @endif

            @if ($v->resend === 'safe')
                <div class="px-1.5 py-[3px]">
                    <button type="button" class="bubble-action" wire:click="{{ $resendOn ?? '$parent' }}.resend({{ $message->id }}, true)">Tentar de novo</button>
                </div>
            @elseif ($v->resend === 'confirm')
                <div class="px-1.5 py-[3px]">
                    <button type="button" class="bubble-action" wire:click="{{ $resendOn ?? '$parent' }}.resend({{ $message->id }}, true)" data-confirm="Esta mensagem pode já ter sido enviada. Confira no celular do cliente antes de tentar de novo. Tentar de novo mesmo assim?" data-confirm-label="Tentar de novo" data-confirm-tone="primary">Tentar de novo</button>
                </div>
            @endif

            @if ($v->timeMode === 'below')
                <div class="px-1.5 py-[3px]">
                    @include('livewire.inbox.message-time', ['mode' => 'below'])
                </div>
            @elseif ($v->timeMode === 'pill')
                @include('livewire.inbox.message-time', ['mode' => 'pill'])
            @endif
        </div>
    </div>
@endforeach
