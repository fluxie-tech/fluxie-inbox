{{-- Player de áudio no estilo dos apps de chat: play cheio, onda, tempo e velocidade (o <audio> nativo não tem velocidade). A lógica
     está em resources/js/audio-player.js; wire:ignore impede o Livewire de refazer o player a cada atualização.
     Grade de três colunas: play, onda e velocidade dividem a linha 1 (por isso ficam alinhados); a duração fica na linha 2, sob a
     onda, e a hora da bolha (fora deste `wire:ignore`) à direita da mesma linha. A largura vem da caixa `audio-bubble`. --}}
<div wire:ignore x-data="audioPlayer" data-audio-player data-src="{{ $url }}" data-message-id="{{ $messageId }}"@if ($inbound) data-inbound="1"@endif class="grid w-full grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 text-ink">
    <audio x-ref="audio" preload="none" class="hidden"></audio>

    <button
        type="button"
        x-on:click="toggle()"
        x-bind:aria-label="playing ? 'Pausar áudio' : 'Reproduzir áudio'"
        aria-label="Reproduzir áudio"
        class="row-start-1 flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-ink ring-1 ring-line transition-transform hover:scale-105 active:scale-95"
    >
        {{-- O ícone segue em 20 px dentro do botão de 36. O triângulo do play parece deslocado para a esquerda no centro do círculo: `ms-0.5` o compensa. --}}
        <flux:icon.play variant="solid" x-show="! playing" class="ms-0.5 size-5" />
        <flux:icon.pause variant="solid" x-show="playing" style="display: none" class="size-5" />
    </button>

    <div
        role="slider"
        tabindex="0"
        aria-label="Posição do áudio"
        aria-valuemin="0"
        aria-valuemax="100"
        x-bind:aria-valuenow="progressPercent"
        aria-valuetext="0:00"
        x-bind:aria-valuetext="timeLabel"
        x-on:pointerdown="seekStart($event)"
        x-on:pointermove="seekMove($event)"
        x-on:keydown="seekKey($event)"
        x-ref="wave"
        class="row-start-1 flex h-8 cursor-pointer touch-none items-center gap-[2px]"
    >
        <template x-for="(_, index) in bars" x-bind:key="index">
            <span aria-hidden="true" class="w-[3px] shrink-0 rounded-full transition-[height] duration-150 motion-reduce:transition-none" x-bind:style="barStyle(index)"></span>
        </template>
    </div>

    {{-- A velocidade vem depois da onda, na linha do play (como no WhatsApp). --}}
    <button
        type="button"
        x-on:click="cycleSpeed()"
        aria-label="Velocidade de reprodução"
        class="col-start-3 row-start-1 inline-flex min-h-6 shrink-0 items-center self-center rounded-full px-2 py-0.5 text-xs font-semibold text-ink-2 tabular-nums ring-1 ring-ink/20 transition-colors hover:bg-ink/5 hover:text-ink"
        x-text="speed + '×'"
    >1×</button>

    {{-- A duração fica à esquerda; a hora e os tiques da bolha ficam à direita da mesma linha (`message-time`, modo `audio`, que o
         `media.blade.php` põe fora deste `wire:ignore` para os tiques seguirem atualizando). --}}
    <div data-testid="audio-meta" class="col-start-2 flex items-center gap-1">
        @if ($inbound)
            {{-- Microfone: cinza antes de ouvir, `read` depois do fim; o texto para leitor de tela não rouba o foco. --}}
            <span data-testid="audio-heard" x-bind:class="heard ? 'text-read' : 'text-ink-3'" class="inline-flex">
                <flux:icon.microphone variant="solid" class="size-3.5" aria-hidden="true" />
                <span class="sr-only" x-text="heardLabel">Áudio não ouvido</span>
            </span>
        @endif
        <span class="text-xs leading-4 text-ink-2 tabular-nums" x-text="metaLabel">0:00</span>
    </div>
</div>
