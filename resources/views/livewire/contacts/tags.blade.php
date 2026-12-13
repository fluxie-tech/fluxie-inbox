{{-- Etiquetas do contato na ficha: chips (com remover) e o seletor do que ainda falta. Some o bloco inteiro se não há o que mostrar nem aplicar.
     Com `$bare` (painel do Inbox, dentro do bloco "Etiquetas do contato") não tem título e, sem nada a mostrar, diz que não há etiquetas; sem ele, tem o título "Etiquetas" (ficha completa e formulário). --}}
@php($bare = $bare ?? false)
@if ($contactTags->isNotEmpty() || (! $readonly && $availableTags->isNotEmpty()))
    <div data-testid="contact-tags">
        @unless ($bare)
            <h3 class="text-xs font-semibold text-ink-3">Etiquetas</h3>
        @endunless
        <div @class(['flex flex-wrap items-center gap-1.5', 'mt-1' => ! $bare])>
            @foreach ($contactTags as $tag)
                <span class="inline-flex items-center gap-0.5" wire:key="contact-tag-{{ $tag->id }}" wire:transition="contact-tag-{{ $tag->id }}">
                    <x-tag-chip :tag="$tag" :title="$tag->name" />
                    @unless ($readonly)
                        <flux:button size="xs" variant="subtle" icon="x-mark" inset wire:click="removeTag({{ $tag->id }})" aria-label="Remover etiqueta {{ $tag->name }}" />
                    @endunless
                </span>
            @endforeach
            @if (! $readonly && $availableTags->isNotEmpty())
                <x-tag-picker :tags="$availableTags" label="Adicionar etiqueta ao contato" method="addTag" placeholder="Adicionar…" class="w-full" />
            @endif
        </div>
        @error('tag')
            <p class="mt-1 text-xs text-danger" role="alert">{{ $message }}</p>
        @enderror
    </div>
@elseif ($bare)
    <p class="text-xs text-ink-3">Nenhuma etiqueta.</p>
@endif
