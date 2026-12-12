@props(['text'])

{{-- Prévia de uma mensagem que o app envia, na bolha da equipe (mesmo estilo da conversa). As quebras de linha do texto são mantidas. --}}
@if (trim((string) $text) === '')
    <p {{ $attributes->class('text-xs text-ink-3') }}>Escreva o texto para ver a prévia.</p>
@else
    <div {{ $attributes->class('flex justify-end pe-2') }}>
        <div class="bubble bubble--out bubble--tail">
            <p class="px-2 py-1 break-words whitespace-pre-wrap">{{ $text }}</p>
        </div>
    </div>
@endif
