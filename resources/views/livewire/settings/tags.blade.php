@use('App\Enums\TagColor')
<x-settings-page route="configuracoes.etiquetas" title="Etiquetas" subtitle="Etiqueta do contato diz quem é o cliente e acompanha o contato (VIP, revenda); etiqueta da conversa diz o assunto do atendimento. A Automação aplica as duas (bloco Etiquetar) e a fila filtra por elas. Apagar uma etiqueta a remove de todos.">
    <x-slot:actions>
        <flux:button size="sm" variant="primary" icon="plus" wire:click="newTag('conversa')">Nova etiqueta</flux:button>
    </x-slot:actions>

    @php
        $rows = $contactTags->concat($ticketTags);
        // A prévia do painel: a etiqueta que está sendo escrita, nos dois formatos (contato e conversa).
        $sample = (object) ['name' => $name !== '' ? $name : 'Etiqueta', 'color' => TagColor::tryFrom($color) ?? TagColor::ARDOSIA];
    @endphp

    <div class="mt-6">
        {{-- Padrão `.table-cards` (docs/ui-botoes.md): abaixo de `lg` cada etiqueta é um card (chip e ações na primeira linha). --}}
        <div data-panel class="lg:overflow-hidden lg:rounded-xl lg:border lg:border-line lg:bg-surface">
            <p class="mb-2 text-xs text-ink-3 lg:mb-0 lg:px-4 lg:pt-3">{{ $rows->count() }} {{ $rows->count() === 1 ? 'etiqueta' : 'etiquetas' }}</p>
            @if ($rows->isEmpty())
                <x-empty-state icon="tag" title="Nenhuma etiqueta cadastrada." description="Crie etiquetas para o contato (VIP, revenda) e para o assunto da conversa." />
            @else
                <flux:table role="table" aria-label="Etiquetas" class="table-cards w-full">
                    <thead role="rowgroup" class="bg-canvas" data-flux-columns>
                        <tr role="row">
                            <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal lg:w-56"><span class="text-xs font-semibold text-ink-3">Etiqueta</span></flux:table.column>
                            <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Escopo</span></flux:table.column>
                            <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Uso</span></flux:table.column>
                            <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="sr-only">Ações</span></flux:table.column>
                        </tr>
                    </thead>
                    <flux:table.rows role="rowgroup">
                        @foreach ($rows as $tag)
                            @php
                                $ofContact = $tag->scope === \App\Enums\TagScope::CONTATO;
                                $uses = $ofContact ? $tag->contacts_count : $tag->tickets_count;
                                $unit = $ofContact ? ($uses === 1 ? 'contato' : 'contatos') : ($uses === 1 ? 'ticket' : 'tickets');
                            @endphp
                            <flux:table.row wire:key="tag-{{ $tag->id }}" role="row">
                                <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                                    <x-tag-chip :tag="$tag" :conversation="! $ofContact" :title="$tag->name" />
                                </flux:table.cell>
                                <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                                    <span class="table-cards-label" aria-hidden="true">Escopo</span>
                                    <x-status-badge tone="neutral">{{ $ofContact ? 'Contato' : 'Conversa' }}</x-status-badge>
                                </flux:table.cell>
                                <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                                    <span class="table-cards-label" aria-hidden="true">Uso</span>
                                    <span class="text-xs text-ink-3">{{ $uses }} {{ $unit }}</span>
                                </flux:table.cell>
                                <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! text-end whitespace-nowrap">
                                    <flux:button size="xs" variant="subtle" icon="pencil-square" wire:click="edit({{ $tag->id }})" aria-label="Editar {{ $tag->name }}" />
                                    <flux:button size="xs" variant="subtle" icon="trash" class="hover:text-danger! focus-visible:text-danger!" wire:click="delete({{ $tag->id }})" data-confirm="Apagar a etiqueta {{ $tag->name }}?" data-confirm-label="Apagar" data-confirm-tone="danger" aria-label="Apagar {{ $tag->name }}" />
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </div>
    </div>

    {{-- Painel lateral de 480 px (folha abaixo de `lg`). Fechar por X, Esc ou clique fora não descarta o que foi digitado (`inboxModal`, só o que mudou desde a abertura). --}}
    {{-- Sem `.live`: o servidor abre o formulário e o modal, ao abrir, mandava um segundo pedido só para repetir o valor. Fechar não avisa o servidor (o `showForm` dele só acerta no próximo pedido) e não perde nada: abrir de novo (`edit` ou o botão de novo) recomeça o formulário pelo servidor. --}}
    <flux:modal wire:model.self="showForm" variant="flyout" position="right" class="sheet w-full max-lg:max-w-none lg:max-w-[30rem]" data-testid="tag-panel" :closable="false">
        <x-flyout-close />
        @if ($showForm)
            <form wire:submit="save" x-data="inboxModal" data-changes-only class="space-y-5">
                <flux:heading level="2" size="lg" id="tag-title">{{ $editingId ? 'Editar etiqueta' : 'Nova etiqueta' }}</flux:heading>

                <flux:input label="Nome" wire:model.live.debounce.400ms="name" maxlength="40" autofocus />

                <flux:radio.group wire:model="scope" label="De quem é">
                    @foreach (\App\Enums\TagScope::cases() as $option)
                        <flux:radio :value="$option->value" :label="$option->label()" />
                    @endforeach
                </flux:radio.group>

                <fieldset>
                    <legend class="mb-2 text-sm font-medium text-ink">Cor</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($palette as $tone)
                            <label class="tag-{{ $tone->value }} flex cursor-pointer items-center justify-center pointer-coarse:size-11" title="{{ $tone->label() }}">
                                <input type="radio" name="tag-color" wire:model.live="color" value="{{ $tone->value }}" class="peer sr-only" aria-label="{{ $tone->label() }}">
                                <span class="block size-7 rounded-full bg-[var(--tag-line)] ring-offset-2 ring-offset-surface peer-checked:ring-2 peer-checked:ring-ink peer-focus-visible:ring-2 peer-focus-visible:ring-ink" aria-hidden="true"></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                @error('color')
                    <p class="text-xs text-danger" role="alert">{{ $message }}</p>
                @enderror

                <div class="space-y-2">
                    <p class="text-xs text-ink-3">Prévia</p>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-tag-chip :tag="$sample" />
                        <x-tag-chip :tag="$sample" conversation />
                    </div>
                    <p class="text-xs text-ink-3">Do contato (quadrada) e da conversa (redonda).</p>
                </div>

                <p role="status" x-text="warning" class="text-sm text-warn empty:hidden"></p>

                <div class="flex justify-end gap-2">
                    <flux:button type="button" size="sm" variant="subtle" wire:click="cancel">Cancelar</flux:button>
                    <flux:button type="submit" size="sm" variant="primary">Salvar</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</x-settings-page>
