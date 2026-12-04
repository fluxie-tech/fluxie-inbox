{{-- Avisa o servidor se a aba está visível (o visto da equipe só vale com a aba aberta); ver resources/js/transcript-visibility.js.
     Só no Inbox: ele grava `$wire.visible`, que existe no componente Transcript e não em History\Index (somente leitura). --}}
@unless ($readonly)
    <span wire:key="transcript-visibility" x-data="transcriptVisibility" hidden aria-hidden="true"></span>
@endunless

@php
    $tz = config('app.display_timezone');
    // Só as 20 últimas bolhas levam nome de transição, e só no Inbox (`$animate`): o Histórico não anima ao trocar de ticket.
    // Cada nome é único na página e o morph custa por nome.
    $recentIds = $messages->take(-20)->pluck('id');
@endphp

@php
    // Só as mensagens que estão na página têm âncora; a citada que ficou para trás aparece sem rolar até ela.
    $localIds = $messages->pluck('id', 'wa_message_id');
@endphp

@php
    // Notas internas (só no Inbox; o Histórico não passa `$notes`) entram na conversa pelo horário, com separador de dia e grupos por autor.
    $timeline = app(\App\Services\Inbox\TranscriptTimeline::class)->build($messages, $notes ?? collect(), $tz, now(), auth()->id());
@endphp

{{-- Botão direito (resources/js/conversation-context-menu.js): na bolha com menu abre o da setinha; no texto selecionado, o "Copiar" daqui.
     Link, imagem, vídeo, arquivo e campo ficam com o menu do navegador. Os dois menus são `fixed`, pelo mesmo motivo do menu da bolha. --}}
<div
    @class(['flex flex-1 flex-col justify-center' => count($timeline) === 0])
    x-data="conversationContextMenu"
    x-on:contextmenu="onContextMenu($event)"
    x-on:contextmenu.window="outside($event)"
    x-on:keydown="onKeydown($event)"
    x-on:keydown.escape.window.capture="escape($event)"
    x-on:conversation-menu-open.window="closeUnless($event)"
    x-on:scroll.window.capture="open = false"
    x-on:resize.window="open = false"
>
    <div data-selection-menu x-ref="menu" x-cloak x-show="open" x-bind:style="style" x-bind:class="placed ? 'opacity-100 scale-100' : 'opacity-0 scale-95'" x-transition:leave="transition duration-100 ease-out" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" x-on:click.outside="open = false" x-on:click="open = false" role="menu" class="fixed z-50 min-w-36 rounded-md border border-line bg-surface p-1 text-xs shadow-md transition duration-150 ease-[cubic-bezier(0.23,1,0.32,1)]">
        <button type="button" role="menuitem" x-on:click="copySelection()" class="flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><svg class="size-4 text-ink-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M7 3.5A1.5 1.5 0 0 1 8.5 2h6A1.5 1.5 0 0 1 16 3.5v8a1.5 1.5 0 0 1-1.5 1.5h-6A1.5 1.5 0 0 1 7 11.5v-8Z"/><path d="M4 6a1.5 1.5 0 0 0-1.5 1.5v8A1.5 1.5 0 0 0 4 17h6a1.5 1.5 0 0 0 1.5-1.5V15H8.5A3.5 3.5 0 0 1 5 11.5V6H4Z"/></svg>Copiar</button>
    </div>

@if (count($timeline) === 0)
    <x-empty-state compact icon="chat-bubble-left-right" title="Nenhuma mensagem neste atendimento ainda." />
@endif

@foreach ($timeline as $row)
    @if ($row->kind === 'day')
        <div data-testid="day-separator" role="separator" class="flex items-center gap-2.5 py-1 text-xs text-ink-2 {{ $loop->first ? '' : 'mt-2' }}">
            <span class="h-px flex-1 bg-line"></span>
            <span>{{ $row->dayLabel }}</span>
            <span class="h-px flex-1 bg-line"></span>
        </div>
        @continue
    @endif

    @if ($row->kind === 'note')
        @include('livewire.inbox.note', ['note' => $row->item, 'first' => $loop->first, 'isNew' => $row->item->id > ($highlightNotesAfter ?? PHP_INT_MAX) && $row->item->created_at >= ($highlightNotesSince ?? now()->addYear()) && $row->item->user_id !== auth()->id()])
        @continue
    @endif

    @php
        $message = $row->item;
        $out = $message->direction === \App\Enums\MessageDirection::OUT;
        $outside = $message->origin === \App\Enums\MessageOrigin::FORA_DO_PAINEL;
        $tick = match ($message->delivery_status) {
            \App\Enums\DeliveryStatus::FAILED => ['Falhou', 'falhou ao enviar', 'text-danger'],
            \App\Enums\DeliveryStatus::READ => ['Lida', '✓✓', 'text-read'],
            \App\Enums\DeliveryStatus::DELIVERED => ['Entregue', '✓✓', ''],
            \App\Enums\DeliveryStatus::SENT => ['Enviada', '✓', ''],
            \App\Enums\DeliveryStatus::QUEUED => ['Aguardando conexão', '⏳', 'text-warn'],
            default => ['Enviando', '…', ''],
        };
        // `kind` só devolve algo diferente de `none` para mensagem que falhou: poupa o cálculo nas demais (até 200 por render).
        // Hora e tiques sempre no canto inferior direito: no fim do texto (inline), sobre foto/vídeo sem legenda (overlay), na linha do áudio (audio), dentro do cartão de arquivo (card), em pílula sob a figurinha solta (pill) ou na base (below).
        $visual = $message->hasMedia() && ($message->media_ref !== null || $message->media_path !== null)
            && ((str_starts_with((string) $message->media_mime, 'image/') && $message->media_mime !== 'image/webp') || str_starts_with((string) $message->media_mime, 'video/'));
        // Áudio com arquivo: a hora vai para a linha da duração, dentro da caixa do player (ver `media.blade.php`).
        $audio = $message->hasMedia() && ($message->media_ref !== null || $message->media_path !== null) && str_starts_with((string) $message->media_mime, 'audio/');
        // Documento com arquivo: a hora vai dentro do cartão (ver `media.blade.php`).
        $document = $message->hasMedia() && ($message->media_ref !== null || $message->media_path !== null)
            && ! preg_match('#^(image|video|audio)/#', (string) $message->media_mime) && ! in_array($message->type, ['view_once', 'location', 'contact'], true);
        // Figurinha simples (cliente ou equipe no meio do grupo) fica sem bolha, com a hora numa pílula embaixo; com citação, apagada, nota,
        // legenda, falha ou fila (o aviso e o Reenviar moram na bolha), nome do atendente, bot ou celular ela volta para a bolha.
        $sticker = $message->media_mime === 'image/webp' && ($message->media_ref !== null || $message->media_path !== null)
            && ! $message->quoted_snapshot && ! $message->revoked_at && $message->body === '' && $row->author === null
            && ! in_array($message->delivery_status, [\App\Enums\DeliveryStatus::FAILED, \App\Enums\DeliveryStatus::QUEUED], true)
            && ! in_array($message->origin, [\App\Enums\MessageOrigin::FORA_DO_PAINEL, \App\Enums\MessageOrigin::BOT], true);
        $timeMode = match (true) {
            $sticker => 'pill',
            $message->body !== '' && ! in_array($message->type, ['location', 'contact', 'view_once'], true) => 'inline',
            $visual && $message->body === '' => 'overlay',
            $audio => 'audio',
            $document => 'card',
            default => 'below',
        };
        // Folga igual dos dois lados (px-3). Com mouse o botão cobre o canto por cima do conteúdo, com degradê, como no WhatsApp Web; só no toque (sem hover) pe-9 reserva o espaço dele.
        $hasMenu = ! $readonly && ! $message->revoked_at && (auth()->user()?->can('reply', $message) ?? false);
        // Degradê só funciona sobre texto; com citação ou mídia no topo da bolha (sem rótulo antes) o botão vira um círculo flutuante.
        $menuOverMedia = $message->origin !== \App\Enums\MessageOrigin::BOT && ! $outside
            && ($message->quoted_snapshot || $message->hasMedia() || in_array($message->type, ['view_once', 'location', 'contact'], true));
        // Cauda e canto reto só na primeira bolha do grupo; a tracejada (celular) fica sempre `rounded-lg`, sem cauda.
        $tail = ! $row->continues && ! $outside && ! $sticker;
        $resend = $out && ! $readonly && $message->delivery_status === \App\Enums\DeliveryStatus::FAILED
            ? app(\App\Services\Inbox\ResendTicketMessage::class)->kind($message, auth()->user())
            : 'none';
    @endphp

    <div wire:key="message-{{ $message->id }}" @if (($animate ?? false) && $recentIds->contains($message->id)) wire:transition="message-{{ $message->id }}" @endif id="message-{{ $message->id }}" class="group/row flex items-center gap-1 {{ $out ? 'justify-end' : 'justify-start' }} {{ $message->reactions->isNotEmpty() ? 'mb-3' : '' }} {{ $row->continues ? 'mt-0.5' : ($loop->first ? '' : 'mt-2') }}">
        <div x-data="messageEdit" class="group relative max-w-[min(75%,68ch)] text-sm text-ink {{ $sticker ? 'flex flex-col gap-3' : 'rounded-lg shadow-[0_1px_0.5px_rgb(0_0_0/0.13)] '.($outside ? 'p-[2px]' : 'p-[3px]') }} {{ $tail ? ($out ? 'rounded-se-none' : 'rounded-ss-none') : '' }} {{ $hasMenu && ! $sticker ? '[@media(hover:none)]:pe-9' : '' }} {{ match (true) {
            // Cada tipo tem a sua cara: cliente (cheia, branca), nossa (neutro suave), bot (tom do bot) e enviada pelo celular
            // (tracejada). O âmbar fica só para nota interna e aviso. A figurinha solta não tem fundo: só define a cor da pílula da hora.
            $sticker => ($out ? 'items-end [--bubble-bg:var(--color-bubble-out)]' : 'items-start [--bubble-bg:var(--color-surface)]'),
            $outside => 'border border-dashed border-ink-3 bg-(--bubble-bg) [--bubble-bg:var(--color-surface)]',
            $message->origin === \App\Enums\MessageOrigin::BOT => 'bg-(--bubble-bg) [--bubble-bg:color-mix(in_oklab,var(--color-bot)_15%,var(--color-canvas))]',
            $out => 'bg-(--bubble-bg) [--bubble-bg:var(--color-bubble-out)]',
            default => 'bg-(--bubble-bg) [--bubble-bg:var(--color-surface)]',
        } }}" @if ($sticker) data-testid="sticker-standalone" @endif @if ($row->continues) data-continues="1" @endif @if ($hasMenu) data-message-menu="{{ $message->id }}" tabindex="-1" @endif>
            @if ($tail)
                @include('livewire.inbox.bubble-tail', ['out' => $out])
            @endif

            @if ($row->author)
                <p data-testid="author-line" class="px-1.5 pt-[3px] text-xs font-semibold text-ink">{{ $row->author }}</p>
            @endif

            @if ($message->origin === \App\Enums\MessageOrigin::BOT)
                <div class="px-1.5 py-[3px]">
                    <p class="mb-0.5 font-mono text-xs tracking-wide text-bot uppercase">Automação · resposta automática</p>
                </div>
            @endif

            @if ($outside)
                <div class="px-1.5 py-[3px]">
                    <p class="flex items-center gap-1 text-xs text-ink-2"><flux:icon.device-phone-mobile class="size-3.5" />Enviada pelo celular</p>
                </div>
            @endif

            @if ($message->quoted_snapshot)
                <button type="button" data-quote-target="{{ $localIds[$message->quoted_wa_message_id] ?? '' }}" class="block w-full rounded-md border-s-[3px] border-quote bg-black/6 dark:bg-black/22 ps-2 pe-1.5 py-1 text-start text-xs">
                    @include('livewire.inbox.quote-preview', ['quote' => $message->quoted_snapshot, 'variant' => 'bubble'])
                </button>
            @endif

            @if ($message->revoked_at)
                <div class="px-1.5 py-[3px]">
                    <p data-testid="revoked-notice" class="flex items-center gap-1 text-sm text-ink-2 italic"><flux:icon.no-symbol class="size-4" />{{ $out ? ($message->origin === \App\Enums\MessageOrigin::PAINEL ? 'Mensagem apagada pelo atendente' : 'Mensagem apagada no celular') : 'Mensagem apagada pelo cliente' }}</p>
                </div>
            @endif

            @if ($message->hasMedia() || in_array($message->type, ['view_once', 'location', 'contact'], true))
                @include('livewire.inbox.media', ['message' => $message])
            @endif

            @if ($message->body !== '' && ! in_array($message->type, ['location', 'contact'], true))
                <div class="flow-root px-1.5 py-[3px]">
                    <p x-show="! editing" class="break-words whitespace-pre-wrap">{{ \App\Support\WhatsAppText::html($message->body) }}@if ($timeMode === 'inline')@include('livewire.inbox.message-time', ['mode' => 'inline'])@endif</p>
                    @if (! $readonly)
                        @can('edit', $message)
                            <div x-cloak x-show="editing" class="space-y-1">
                                <textarea x-model="text" rows="3" maxlength="4096" class="w-full rounded-md border border-line bg-surface px-2 py-1 text-sm" aria-label="Novo texto da mensagem"></textarea>
                                <div class="flex justify-end gap-2 text-xs">
                                    <flux:button type="button" size="xs" variant="subtle" x-on:click="editing = false">Cancelar</flux:button>
                                    <flux:button type="button" size="xs" variant="primary" x-on:click="saveEdit({{ $message->id }})">Salvar</flux:button>
                                </div>
                            </div>
                        @endcan
                    @endif
                </div>
            @elseif ($message->body === '' && ! $message->hasMedia() && $message->type !== 'view_once')
                <div class="px-1.5 py-[3px]">
                    <p class="break-words whitespace-pre-wrap">[{{ $message->type }}]</p>
                </div>
            @endif

            @if ($message->edits->isNotEmpty())
                <div class="px-1.5 py-[3px]">
                    <div class="space-y-0.5 border-l-2 border-line pl-2 text-xs text-ink-2">
                        @foreach ($message->edits as $edit)
                            <p class="break-words whitespace-pre-wrap"><span class="font-mono text-xs uppercase">Antes:</span> {{ $edit->previous_body }}</p>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($message->reactions->isNotEmpty())
                {{-- Pastilha presa à borda de baixo da bolha, por fora, como no WhatsApp; a linha ganha uma folga (`mb-3`) para ela não encostar na próxima. --}}
                <div data-testid="reactions" @class(['absolute flex gap-0.5 text-xs', '-bottom-3 start-2' => ! $sticker, 'top-[148px]' => $sticker, 'start-2' => $sticker && ! $out, 'end-2' => $sticker && $out])>
                    @foreach ($message->reactions as $reaction)
                        <span class="rounded-full border-2 border-talk bg-surface px-1.5 py-0.5" title="{{ $reaction->by === 'me' ? 'Reação do número da empresa' : 'Reação do cliente' }}">{{ $reaction->emoji }}</span>
                    @endforeach
                </div>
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

            @if ($resend === 'safe')
                <div class="px-1.5 py-[3px]">
                    <flux:button type="button" size="xs" variant="subtle" wire:click="$parent.resend({{ $message->id }}, true)">Reenviar</flux:button>
                </div>
            @elseif ($resend === 'confirm')
                <div class="px-1.5 py-[3px]">
                    <flux:button type="button" size="xs" variant="subtle" wire:click="$parent.resend({{ $message->id }}, true)" data-confirm="Esta mensagem pode já ter sido enviada. Confira no celular do cliente antes de reenviar. Reenviar mesmo assim?" data-confirm-label="Reenviar" data-confirm-tone="primary">Reenviar</flux:button>
                </div>
            @endif

            @if ($hasMenu)
                {{-- O menu é `fixed`: dentro da área rolável da conversa ele seria cortado pelo `overflow` e passaria por baixo do campo de resposta.
                     A posição vem do botão: abaixo dele, ou acima se não couber, e sempre dentro da tela. --}}
                <div
                    x-data="messageMenu"
                    x-on:conversation-menu-open.window="closeUnless($event)"
                    x-on:keydown.escape.window.capture="escape($event)"
                    x-on:scroll.window.capture="open = false"
                    x-on:resize.window="open = false"
                    class="absolute end-1 top-1"
                >
                    <button type="button" data-testid="message-menu-button" x-ref="button" x-on:click="toggle()" x-bind:aria-expanded="open" aria-haspopup="menu" aria-label="Ações da mensagem" class="inline-flex min-h-6 min-w-6 items-center justify-center {{ $menuOverMedia ? 'rounded-full bg-surface shadow-sm' : 'rounded-md bg-[linear-gradient(to_right,transparent,var(--bubble-bg)_40%)] ps-3 pe-1' }} text-ink-3 pointer-events-none opacity-0 translate-x-1 transition-[opacity,translate] duration-(--duration-base) ease-(--ease-out) group-hover:translate-x-0 group-hover:opacity-100 hover:text-ink focus-visible:translate-x-0 focus-visible:opacity-100 motion-reduce:translate-x-0 [@media(hover:none)]:translate-x-0 [@media(hover:none)]:opacity-100 group-hover:pointer-events-auto focus-visible:pointer-events-auto [@media(hover:none)]:pointer-events-auto">
                        <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 0 1 1.06 0L10 10.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
                    </button>
                    <div x-ref="menu" x-cloak x-show="open" x-bind:style="style" x-bind:class="placed ? 'opacity-100 scale-100' : 'opacity-0 scale-95'" x-transition:leave="transition duration-100 ease-out" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" x-on:click.outside="open = false" x-on:click="open = false" role="menu" class="fixed z-50 min-w-36 rounded-md border border-line bg-surface p-1 text-xs shadow-md transition duration-150 ease-[cubic-bezier(0.23,1,0.32,1)]">
                        @can('react', $message)
                            <div class="flex gap-0.5 rounded-full border border-line bg-canvas px-1 py-0.5" role="group" aria-label="Reagir">
                                @foreach (\App\Services\Inbox\ReactToMessage::EMOJIS as $emoji)
                                    <button type="button" role="menuitem" wire:click="$parent.react({{ $message->id }}, '{{ $emoji }}')" class="rounded px-1 py-0.5 text-base hover:bg-canvas">{{ $emoji }}</button>
                                @endforeach
                            </div>
                        @endcan
                        <button type="button" role="menuitem" wire:click="$parent.reply({{ $message->id }})" class="mt-1 flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><svg class="size-4 text-ink-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.7 3.3a.75.75 0 0 1 0 1.06L4.86 7.2H11a5 5 0 0 1 5 5v2.05a.75.75 0 0 1-1.5 0V12.2a3.5 3.5 0 0 0-3.5-3.5H4.86L7.7 11.54a.75.75 0 1 1-1.06 1.06l-4.12-4.12a.75.75 0 0 1 0-1.06l4.12-4.12a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd"/></svg>Responder</button>
                        @if ($message->body !== '' && ! in_array($message->type, ['location', 'contact'], true))
                            <button type="button" role="menuitem" x-on:click="copy(@js($message->body))" class="flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><svg class="size-4 text-ink-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M7 3.5A1.5 1.5 0 0 1 8.5 2h6A1.5 1.5 0 0 1 16 3.5v8a1.5 1.5 0 0 1-1.5 1.5h-6A1.5 1.5 0 0 1 7 11.5v-8Z"/><path d="M4 6a1.5 1.5 0 0 0-1.5 1.5v8A1.5 1.5 0 0 0 4 17h6a1.5 1.5 0 0 0 1.5-1.5V15H8.5A3.5 3.5 0 0 1 5 11.5V6H4Z"/></svg>Copiar</button>
                        @endif
                        @if ($message->body !== '' && ! in_array($message->type, ['location', 'contact'], true))
                            @can('reply', $message->ticket)
                                <button type="button" role="menuitem" x-on:click="noteFrom(@js($message->body))" class="flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><svg class="size-4 text-ink-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M4 2a2 2 0 0 0-2 2v9.5a.5.5 0 0 0 .8.4L5.67 11H16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H4Zm2 3.25a.75.75 0 0 1 .75-.75h6.5a.75.75 0 0 1 0 1.5h-6.5A.75.75 0 0 1 6 5.25Zm.75 2.25a.75.75 0 0 0 0 1.5h3.5a.75.75 0 0 0 0-1.5h-3.5Z" clip-rule="evenodd"/></svg>Adicionar texto às notas</button>
                            @endcan
                        @endif
                        <button type="button" role="menuitem" x-on:click.stop="info = ! info" x-bind:aria-expanded="info" class="flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><svg class="size-4 text-ink-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.25v3.25a.75.75 0 0 0 1.5 0V9.75A.75.75 0 0 0 10 9H9Z" clip-rule="evenodd"/></svg>Dados da mensagem</button>
                        <dl x-cloak x-show="info" class="mx-2 mb-1 space-y-0.5 border-l-2 border-line ps-2 tabular-nums text-xs text-ink-3">
                            @if ($out)
                                <div class="flex justify-between gap-3"><dt>Enviada</dt><dd>{{ $message->sent_at->timezone($tz)->format('d/m H:i') }}</dd></div>
                                @if ($message->delivered_at)
                                    <div class="flex justify-between gap-3"><dt>Entregue</dt><dd>{{ $message->delivered_at->timezone($tz)->format('d/m H:i') }}</dd></div>
                                @endif
                                @if ($message->read_at)
                                    <div class="flex justify-between gap-3"><dt>Lida</dt><dd>{{ $message->read_at->timezone($tz)->format('d/m H:i') }}</dd></div>
                                @endif
                            @else
                                <div class="flex justify-between gap-3"><dt>Recebida</dt><dd>{{ $message->sent_at->timezone($tz)->format('d/m H:i') }}</dd></div>
                            @endif
                        </dl>
                        @can('edit', $message)
                            <button type="button" role="menuitem" x-on:click="startEdit(@js($message->body))" class="flex w-full items-center gap-2 rounded px-2 py-1 text-start hover:bg-canvas"><svg class="size-4 text-ink-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="m13.9 3.6 2.5 2.5a1 1 0 0 1 0 1.4l-8.2 8.2-3.6.9a.5.5 0 0 1-.6-.6l.9-3.6 8.2-8.2a1 1 0 0 1 1.4 0Z"/></svg>Editar</button>
                        @endcan
                        @can('revoke', $message)
                            <button type="button" role="menuitem" wire:click="$parent.revoke({{ $message->id }})" data-confirm="Apagar esta mensagem para todos? O cliente deixa de vê-la; o painel guarda o original." data-confirm-label="Apagar para todos" data-confirm-tone="danger" class="mt-1 flex w-full items-center gap-2 rounded border-t border-line px-2 py-1 pt-1.5 text-start text-danger hover:bg-canvas"><svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8 2a1 1 0 0 0-1 1v1H4.5a.75.75 0 0 0 0 1.5h.4l.7 10a2 2 0 0 0 2 1.9h4.8a2 2 0 0 0 2-1.9l.7-10h.4a.75.75 0 0 0 0-1.5H13V3a1 1 0 0 0-1-1H8Zm1 2V3.5h2V4H9Z" clip-rule="evenodd"/></svg>Apagar para todos</button>
                        @endcan
                    </div>
                </div>
            @endif

            @if ($timeMode === 'below')
                <div class="px-1.5 py-[3px]">
                    @include('livewire.inbox.message-time', ['mode' => 'below'])
                </div>
            @elseif ($timeMode === 'pill')
                @include('livewire.inbox.message-time', ['mode' => 'pill'])
            @endif
        </div>

        @if (! $readonly)
            @can('react', $message)
                {{-- Reação rápida ao lado da bolha, do lado de dentro da conversa. A barra abre na mesma linha (sem sobrepor nada, então nada a corta). --}}
                <div x-data="{ open: false }" data-testid="quick-react" class="flex items-center gap-0.5 {{ $out ? 'order-first' : 'order-last' }}">
                    <div x-cloak x-show="open" x-transition:enter="transition duration-150 ease-[cubic-bezier(0.23,1,0.32,1)]" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition duration-100 ease-out" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" x-on:click.outside="open = false" class="{{ $out ? 'origin-right' : 'origin-left' }} flex gap-0.5 rounded-full border border-line bg-surface px-1 py-0.5 shadow-sm" role="group" aria-label="Reagir">
                        @foreach (\App\Services\Inbox\ReactToMessage::EMOJIS as $emoji)
                            <button type="button" data-testid="quick-react-emoji" wire:click="$parent.react({{ $message->id }}, '{{ $emoji }}')" x-on:click="open = false" class="rounded px-1 text-base hover:bg-canvas">{{ $emoji }}</button>
                        @endforeach
                    </div>
                    <flux:button size="xs" variant="subtle" icon="face-smile" x-show="! open" x-on:click="open = true" aria-label="Reagir à mensagem" title="Reagir" class="opacity-0 group-hover/row:opacity-100 focus-visible:opacity-100 [@media(hover:none)]:opacity-100" />
                </div>
            @endcan
        @endif
    </div>
@endforeach
</div>
