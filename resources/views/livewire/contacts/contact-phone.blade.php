{{-- Número do WhatsApp com a correção (só administrador e supervisor; a ficha de histórico não corrige). A policy decide aqui e de novo no método. --}}
<div>
@if (! $readonly)
    @can('updatePhone', $contact)
        <div class="space-y-1" data-testid="contact-phone">
            @if ($changingPhone)
                <form wire:submit="changePhone" class="space-y-2">
                    <flux:input size="sm" label="Número do WhatsApp" wire:model="phone" placeholder="(11) 91234-5678" autofocus />
                    <div class="flex gap-2">
                        <flux:button type="submit" size="xs" variant="primary">Salvar número</flux:button>
                        <flux:button type="button" size="xs" variant="subtle" wire:click="cancelPhone">Cancelar</flux:button>
                    </div>
                </form>
            @else
                <p class="text-xs text-ink-3">Número do WhatsApp</p>
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-medium tabular-nums text-ink">{{ \App\Support\PhoneFormat::display($contact->wa_id) }}</p>
                    <flux:button size="xs" variant="subtle" icon="pencil-square" wire:click="startPhone">Corrigir</flux:button>
                </div>
            @endif
        </div>
    @endcan
@endif
</div>
