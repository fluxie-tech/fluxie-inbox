{{-- Conteúdo do bloco "Etiquetas da conversa" do painel: chips redondos (com remover) e o seletor do que ainda falta. Sem nada a mostrar nem aplicar, diz que não há etiquetas. --}}
<div x-data="focusTagPicker" data-focus-target="[data-testid=ticket-tags] input[role=combobox]" x-on:tag-removed.self="focus">
    @if ($applied->isNotEmpty() || ($editable && $available->isNotEmpty()))
        <div data-testid="ticket-tags" class="flex flex-wrap items-center gap-1.5">
            @foreach ($applied as $tag)
                <span class="inline-flex items-center gap-0.5" wire:key="ticket-tag-{{ $tag->id }}" wire:transition="ticket-tag-{{ $tag->id }}">
                    <x-tag-chip :tag="$tag" :conversation="true" :title="$tag->name" />
                    @if ($editable)
                        <flux:button size="xs" variant="subtle" icon="x-mark" inset wire:click="removeTag({{ $tag->id }})" aria-label="Remover etiqueta {{ $tag->name }}" />
                    @endif
                </span>
            @endforeach
            @if ($editable && $available->isNotEmpty())
                <x-tag-picker :tags="$available" label="Adicionar etiqueta à conversa" method="addTag" placeholder="Adicionar…" class="w-full" />
            @endif
        </div>
    @else
        <p class="text-xs text-ink-3">Nenhuma etiqueta.</p>
    @endif
</div>
