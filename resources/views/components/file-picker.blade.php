@props(['label' => 'Escolher arquivo', 'empty' => 'Nenhum arquivo escolhido'])

{{-- Seletor de arquivo com o desenho do flux:button outline sm. O input continua sendo o controle (foco, teclado, wire:model);
     o rótulo visível substitui o botão nativo, que vem na língua do navegador. Atributos (wire:model, accept, aria-label) vão no input. --}}
<div x-data="filePicker" data-empty="{{ $empty }}" {{ $attributes->only('class')->class('flex min-w-0 items-center gap-3') }}>
    <label class="relative inline-flex shrink-0">
        <input type="file" x-on:change="picked" {{ $attributes->except('class') }} class="peer absolute inset-0 size-full cursor-pointer opacity-0">
        <span aria-hidden="true" class="inline-flex h-8 pointer-coarse:h-11 items-center gap-2 rounded-md border border-line bg-surface px-3 text-sm font-medium text-ink shadow-xs peer-hover:bg-muted peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent-content">
            <flux:icon.arrow-up-tray variant="micro" class="text-ink-3" />{{ $label }}
        </span>
    </label>
    <span class="min-w-0 truncate text-sm text-ink-2" x-text="shown">{{ $empty }}</span>
</div>
