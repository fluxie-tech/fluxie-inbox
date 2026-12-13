<div>
    @if ($variant === 'segmented')
        <flux:radio.group variant="segmented" size="sm" wire:model.live="density" aria-label="Densidade da Fila" class="sm:w-fit" data-test="queue-density-segmented" x-data="tabIndicator">
            <span data-tab-indicator aria-hidden="true" hidden wire:ignore></span>
            <flux:radio value="confortavel">Confortável</flux:radio>
            <flux:radio value="compacto">Compacto</flux:radio>
        </flux:radio.group>
    @else
        @php
            $compact = $density === 'compacto';
            $hint = $compact ? 'Ver confortável' : 'Ver compacto';
        @endphp
        <flux:button size="sm" variant="subtle" :icon="$compact ? 'queue-list' : 'bars-4'" aria-label="Fila compacta" :title="$hint" :aria-pressed="$compact ? 'true' : 'false'" wire:click="toggle" data-test="queue-density" />
    @endif
</div>
