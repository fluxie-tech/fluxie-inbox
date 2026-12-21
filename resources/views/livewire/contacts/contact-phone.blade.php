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
                {{-- O número já está à vista na linha Telefone da ficha (é o mesmo `wa_id`): aqui fica só a ação; o número segue para o leitor de tela. --}}
                <p class="sr-only">Número do WhatsApp: <span class="tabular-nums">{{ \App\Support\PhoneFormat::display($contact->wa_id) }}</span></p>
                <flux:button size="xs" variant="subtle" icon="pencil-square" wire:click="startPhone">Corrigir número do WhatsApp</flux:button>
            @endif
        </div>
    @endcan
@endif
</div>
