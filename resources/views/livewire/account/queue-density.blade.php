<div>
    @php
        $compact = $density === 'compacto';
        $hint = $compact ? 'Ver confortável' : 'Ver compacto';
    @endphp
    <flux:button size="sm" variant="subtle" :icon="$compact ? 'queue-list' : 'bars-4'" aria-label="Fila compacta" :title="$hint" :aria-pressed="$compact ? 'true' : 'false'" wire:click="toggle" data-test="queue-density" />
</div>
