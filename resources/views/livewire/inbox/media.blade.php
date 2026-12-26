@php
    $mime = (string) $message->media_mime;
    $url = $message->media_ref !== null || $message->media_path !== null ? route('midia', $message) : null;
    $kind = match (true) {
        str_starts_with($mime, 'image/') => 'Foto',
        str_starts_with($mime, 'video/') => 'Vídeo',
        str_starts_with($mime, 'audio/') => 'Áudio',
        default => 'Mensagem',
    };
@endphp

@if ($v->mediaKind === 'view_once')
    <div class="flex items-start gap-2 px-1.5 py-[3px] text-ink-2">
        <flux:icon.eye-slash class="mt-0.5 size-4 shrink-0" />
        <p>
            <span class="font-medium">{{ $kind }} de visualização única.</span>
            O WhatsApp não entrega esse conteúdo ao atendimento: abra no celular ou peça ao cliente que reenvie como foto ou vídeo normal.
        </p>
    </div>
@elseif ($v->mediaKind === 'location')
    <div class="px-1.5 py-[3px]">@include('livewire.inbox.location', ['message' => $message])</div>
@elseif ($v->mediaKind === 'contact')
    <div class="px-1.5 py-[3px]">@include('livewire.inbox.contact', ['message' => $message])</div>
@elseif ($v->mediaKind === 'expired')
    <p class="px-1.5 py-[3px] text-ink-2 italic">Arquivo expirado (os anexos são guardados por 90 dias).</p>
@elseif ($v->mediaKind === 'pending')
    <p class="px-1.5 py-[3px] text-ink-2 italic">{{ $message->created_at?->gt(now()->subMinutes(2)) ? 'Carregando mídia…' : 'Mídia indisponível' }}</p>
@elseif (in_array($v->mediaKind, ['sticker', 'image'], true))
    @if ($v->mediaKind === 'sticker')
        {{-- Figurinha (webp): caixa fixa de 160 px, com ou sem medida, para a conversa não pular ao carregar. --}}
        <div class="relative">
            <a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="{{ $v->out ? 'Figurinha enviada' : 'Figurinha recebida' }}" loading="lazy" class="size-40 rounded-lg object-contain"></a>
            @if ($message->reactions->isNotEmpty() && $v->sticker)
                @include('livewire.inbox.reactions')
            @endif
        </div>
    @else
        {{-- Foto como no WhatsApp: largura fixa e altura máxima; a mais alta que o limite é cortada. A caixa nasce no tamanho final (proporção medida, ou 288 × 320 sem medida). --}}
        @php $photoBox = $message->media_width && $message->media_height ? 'min-h-20 max-h-80' : 'h-80'; @endphp
        {{-- Clique abre a prévia por cima do app (sem nova aba); Esc, clique fora ou no X fecham. A imagem grande só nasce aberta (x-if), senão toda foto baixava ao abrir a conversa. --}}
        <div x-data="photoPreview" x-on:keydown.escape.window.capture="escape" class="relative w-fit max-w-full">
            <button type="button" data-photo-box x-ref="opener" aria-haspopup="dialog" aria-label="{{ $v->out ? 'Ampliar imagem enviada' : 'Ampliar imagem recebida' }}" x-on:click="show" class="block w-72 {{ $photoBox }} max-w-full cursor-zoom-in overflow-hidden rounded-md" @if ($message->media_width && $message->media_height) style="aspect-ratio: {{ (int) $message->media_width }} / {{ (int) $message->media_height }}" @endif><img src="{{ $url }}" alt="{{ $v->out ? 'Imagem enviada' : 'Imagem recebida' }}" loading="lazy" class="size-full object-cover"></button>
            <template x-teleport="body">
                <div data-photo-preview role="dialog" aria-modal="true" aria-label="Imagem" x-trap.inert="open" x-show="open" x-cloak x-on:click="close" class="fixed inset-0 z-50 flex items-center justify-center bg-black/85 p-4">
                    <button type="button" x-ref="closer" autofocus aria-label="Fechar" class="absolute end-4 top-4 rounded-full bg-black/50 px-3 py-1 text-xl text-white">&times;</button>
                    <template x-if="open">
                        <img src="{{ $url }}" alt="{{ $v->out ? 'Imagem enviada' : 'Imagem recebida' }}" class="max-h-full max-w-full object-contain">
                    </template>
                </div>
            </template>
            @if ($v->timeMode === 'overlay')
                @include('livewire.inbox.message-time', ['mode' => 'overlay'])
            @endif
        </div>
    @endif
@elseif ($v->mediaKind === 'audio')
    {{-- A hora e os tiques ficam na linha da duração, dentro desta caixa e fora do `wire:ignore` do player. --}}
    <div data-testid="audio-bubble" class="relative w-72 max-w-full px-1.5 py-[3px]">
        @include('livewire.inbox.audio-player', ['url' => $url, 'messageId' => $message->id, 'inbound' => $message->direction === \App\Enums\MessageDirection::IN, 'wave' => $message->media_waveform, 'seconds' => $message->media_seconds])
        @if ($v->timeMode === 'audio')
            @include('livewire.inbox.message-time', ['mode' => 'audio'])
        @endif
    </div>
@elseif ($v->mediaKind === 'video')
    <div class="relative w-fit max-w-full">
        <video controls preload="metadata" src="{{ $url }}" class="{{ $message->media_height > $message->media_width ? 'aspect-[9/16] w-44' : 'aspect-video w-72' }} max-w-full rounded-md bg-black object-contain"></video>
        {{-- No vídeo a hora sobe acima da barra de controles nativa. --}}
        @if ($v->timeMode === 'overlay')
            <div class="pointer-events-none absolute inset-x-0 top-0 h-7">@include('livewire.inbox.message-time', ['mode' => 'overlay'])</div>
        @endif
    </div>
@else
    {{-- Documento como o cartão do WhatsApp: selo do tipo, nome, "TIPO · tamanho" e a hora dentro do cartão; abaixo, já fora dele, os botões (PDF: Abrir e Baixar; o resto: Baixar) --}}
    @php
        $extension = \App\Support\MediaPresentation::extension($message->media_name, $mime);
        $badge = \App\Support\MediaPresentation::badge($extension);
        $meta = implode(' · ', array_filter([$extension, \App\Support\MediaPresentation::size($message->media_size)]));
        $tones = ['blue' => 'bg-blue-600', 'green' => 'bg-green-600', 'orange' => 'bg-orange-500', 'red' => 'bg-red-600', 'gray' => 'bg-zinc-400'];
    @endphp
    @php $isPdf = $mime === 'application/pdf'; @endphp
    <div @if ($isPdf) x-data="pdfPreview" x-on:keydown.escape.window.capture="escape" @endif class="w-72 max-w-full">
        <div data-document-card class="overflow-hidden rounded-md bg-black/6 dark:bg-black/22">
        <div class="flex items-center gap-3 px-3 py-2">
            <span class="flex size-[34px] shrink-0 items-center justify-center rounded-md text-xs font-bold text-white {{ $tones[$badge['tone']] }}">
                @if ($badge['label'] !== '')
                    {{ $badge['label'] }}
                @else
                    <flux:icon.document-text class="size-5" />
                @endif
            </span>
            <span class="min-w-0 flex-1">
                <span class="line-clamp-2 text-sm font-medium text-ink">{{ $message->media_name ?? 'Arquivo' }}</span>
                @if ($meta !== '')
                    <span data-document-meta class="block text-xs text-ink-2">{{ $meta }}</span>
                @endif
            </span>
        </div>
        @if ($v->timeMode === 'card')
            @include('livewire.inbox.message-time', ['mode' => 'card'])
        @endif
        </div>
        {{-- O PDF abre numa prévia por cima do app (sem nova aba) e também baixa; o resto só baixa (e o sistema abre com o app padrão). --}}
        <div data-document-card @class(['mt-1 text-center text-sm font-medium text-accent-content', 'grid grid-cols-2 gap-1' => $isPdf])>
            @if ($isPdf)
                <button type="button" data-pdf-open x-ref="opener" x-on:click="show" class="block w-full rounded-md py-1.5 hover:bg-black/6 dark:hover:bg-black/22">Abrir</button>
                <template x-teleport="body">
                    <div data-pdf-preview role="dialog" aria-modal="true" aria-label="{{ $message->media_name ?? 'PDF' }}" x-trap.inert="open" x-show="open" x-cloak x-on:click="close" class="fixed inset-0 z-50 flex flex-col gap-2 bg-black/85 p-4">
                        <div class="flex items-center gap-3 text-white">
                            <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ $message->media_name ?? 'Arquivo' }}</span>
                            <a href="{{ $url }}" download="{{ $message->media_name ?? 'arquivo' }}" x-on:click.stop class="rounded-full bg-black/50 px-3 py-1 text-sm">Baixar</a>
                            <button type="button" x-ref="closer" autofocus aria-label="Fechar" class="rounded-full bg-black/50 px-3 py-1 text-xl">&times;</button>
                        </div>
                        <template x-if="open">
                            <iframe src="{{ $url }}" title="{{ $message->media_name ?? 'PDF' }}" x-on:click.stop class="min-h-0 w-full flex-1 rounded-lg bg-white"></iframe>
                        </template>
                    </div>
                </template>
            @endif
            <a href="{{ $url }}" download="{{ $message->media_name ?? 'arquivo' }}" class="block rounded-md py-1.5 hover:bg-black/6 dark:hover:bg-black/22">Baixar</a>
        </div>
    </div>
@endif
