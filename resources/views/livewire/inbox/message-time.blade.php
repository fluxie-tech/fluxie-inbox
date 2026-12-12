{{-- Horário (e tiques) da bolha, sempre no canto inferior direito. `inline`: flutua no fim do texto e cai para a linha de baixo
     quando não cabe; `overlay`: sobre foto/vídeo sem legenda; `audio`: na linha da duração do áudio;
     `below`: na base da bolha (localização, figurinha dentro de bolha); `card`: dentro do cartão de arquivo;
     `pill`: pílula com o fundo da bolha, embaixo da figurinha sem bolha. --}}
<span data-testid="message-time" data-time-mode="{{ $mode }}" @class([
    // `whitespace-nowrap`: no modo `inline` o trecho está dentro de um `<p class="whitespace-pre-wrap">` e herdaria o `pre-wrap`, que
    // preserva as quebras de linha e os recuos deste arquivo (a hora subia, os tiques ficavam no meio e abria um vão entre os dois).
    'items-center gap-1 tabular-nums text-xs whitespace-nowrap',
    'float-end ms-2.5 mt-[3px] leading-4 inline-flex text-ink-2' => $mode === 'inline',
    'mt-1 flex justify-end text-ink-2' => $mode === 'below',
    'flex justify-end px-3 pb-1 leading-4 text-ink-2' => $mode === 'card',
    'inline-flex rounded-lg px-2 py-0.5 text-ink-2 bg-(--bubble-bg) shadow-[0_1px_0.5px_rgb(0_0_0/0.13)]' => $mode === 'pill',
    'absolute end-0 bottom-0 inline-flex leading-4 text-ink-2' => $mode === 'audio',
    'pointer-events-none absolute end-1.5 bottom-1.5 inline-flex rounded bg-black/55 px-1.5 py-0.5 text-white' => $mode === 'overlay',
])>
    @if ($message->edited_at && $message->edits->isNotEmpty())
        {{-- Abre o "Antes:" da bolha (timeline.blade.php); o estado mora no `conversationContextMenu`, que sobrevive ao morph. --}}
        <flux:button type="button" size="xs" variant="ghost" class="-my-1 h-6! px-1! text-ink-2!" x-on:click="toggleBefore({{ $message->id }})" x-bind:aria-expanded="isBefore({{ $message->id }})" aria-controls="before-{{ $message->id }}">editada ·</flux:button>
    @elseif ($message->edited_at)
        <span>editada ·</span>
    @endif
    {{ $message->sent_at->timezone($tz)->format('H:i') }}
    @if ($v->out)
        <span class="font-bold {{ $v->tick[2] }}" aria-label="{{ $v->tick[0] }}">{{ $v->tick[1] }}</span>
    @endif
</span>
