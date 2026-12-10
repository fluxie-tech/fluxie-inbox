<div>
    @php
        $compact = $density === 'compacto';
        $label = $compact ? 'Ver confortável' : 'Ver compacto';
    @endphp
    <flux:button size="sm" variant="subtle" :icon="$compact ? 'queue-list' : 'bars-4'" :aria-label="$label" :tooltip="$label" wire:click="toggle" data-test="queue-density" />
</div>
