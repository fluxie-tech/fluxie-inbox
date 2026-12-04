{{-- Pastilha presa à borda de baixo, por fora, como no WhatsApp: da bolha, ou do invólucro da figurinha solta (`$v->sticker`), do lado em que fica a hora.
     A linha ganha uma folga (`mb-3`) para ela não encostar na próxima. --}}
<div data-testid="reactions" @class(['absolute -bottom-3 flex gap-0.5 text-xs', 'start-2' => ! $v->sticker || ! $v->out, 'end-2' => $v->sticker && $v->out])>
    @foreach ($message->reactions as $reaction)
        <span class="rounded-full border-2 border-talk bg-surface px-1.5 py-0.5" title="{{ $reaction->by === 'me' ? 'Reação do número da empresa' : 'Reação do cliente' }}">{{ $reaction->emoji }}</span>
    @endforeach
</div>
