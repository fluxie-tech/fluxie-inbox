{{-- Busca Ctrl+K (resources/js/command-palette.js): combobox com listbox; a marca da seta é `data-active` + `aria-activedescendant`. --}}
<div>
    <input type="search" id="palette-input" name="q" role="combobox" aria-controls="palette-list" aria-expanded="true" aria-autocomplete="list" maxlength="100" wire:model.live.debounce.200ms="q"
        placeholder="Buscar tela, contato ou protocolo" aria-label="Buscar tela, contato ou protocolo" autocomplete="off"
        class="block h-14 w-full border-0 border-b border-line bg-surface px-4 text-base text-ink placeholder:text-ink-3 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent">

    <div id="palette-list" data-palette-list role="listbox" aria-label="Resultados" class="max-h-80 space-y-3 overflow-y-auto p-2">
        @php($index = 0)
        @foreach (['screens' => 'Telas', 'contacts' => 'Contatos', 'tickets' => 'Tickets'] as $group => $title)
            @if ($results[$group] !== [])
                <div role="group" aria-label="{{ $title }}">
                    <p aria-hidden="true" class="px-3 pb-1 text-xs font-medium text-ink-3">{{ $title }}</p>
                    @foreach ($results[$group] as $row)
                        <a id="palette-option-{{ $index++ }}" href="{{ $row['url'] }}" wire:navigate role="option" data-palette-option class="flex min-h-10 items-center justify-between gap-3 rounded-md px-3 py-1 text-sm text-ink hover:bg-canvas data-[active]:bg-canvas data-[active]:ring-1 data-[active]:ring-line">
                            <span class="truncate">{{ $this->highlight($row['label']) }}</span>
                            @if (isset($row['detail']))
                                <span class="shrink-0 text-xs text-ink-3">{{ $this->highlight($row['detail']) }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endif
        @endforeach
    </div>

    @if ($searching && $results['screens'] === [] && $results['contacts'] === [] && $results['tickets'] === [])
        <p role="status" class="px-5 py-4 text-sm text-ink-3">Nada encontrado</p>
    @endif

    {{-- Sem teclado físico (toque) a legenda não serve. --}}
    <p aria-hidden="true" class="border-t border-line px-4 py-2 text-xs text-ink-3 [@media(hover:none)]:hidden">↑↓ navegar · Enter abrir · Esc fechar</p>
</div>
