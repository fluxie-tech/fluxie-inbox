@use('App\Livewire\Settings\QuickReplies')
<x-settings-page route="configuracoes.respostas" title="Respostas rápidas" subtitle="Digite / na mensagem para inserir. O texto entra editável: leia o histórico antes de enviar valores ou prazos.">
    <x-slot:actions>
        <flux:button size="sm" variant="primary" icon="plus" wire:click="newReply">Nova resposta</flux:button>
    </x-slot:actions>

    <div class="mt-6">
        {{-- Padrão `.table-cards` (docs/ui-botoes.md): abaixo de `lg` cada resposta é um card (atalho e ações na primeira linha). --}}
        <div data-panel class="lg:overflow-hidden lg:rounded-xl lg:border lg:border-line lg:bg-surface">
            <p class="mb-2 text-xs text-ink-3 lg:mb-0 lg:px-4 lg:pt-3">{{ $replies->count() }} {{ $replies->count() === 1 ? 'atalho' : 'atalhos' }}</p>
            @if ($replies->isEmpty())
                <x-empty-state icon="chat-bubble-bottom-center-text" title="Nenhuma resposta cadastrada." description="Cadastre atalhos para as respostas mais comuns." />
            @else
                <flux:table role="table" aria-label="Respostas rápidas" class="table-cards w-full">
                    <thead role="rowgroup" class="bg-canvas" data-flux-columns>
                        <tr role="row">
                            <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal lg:w-36"><span class="text-xs font-semibold text-ink-3">Atalho</span></flux:table.column>
                            <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Texto</span></flux:table.column>
                            <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal lg:w-32"><span class="text-xs font-semibold text-ink-3">Setor</span></flux:table.column>
                            <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="sr-only">Ações</span></flux:table.column>
                        </tr>
                    </thead>
                    <flux:table.rows role="rowgroup">
                        @foreach ($replies as $reply)
                            <flux:table.row wire:key="reply-{{ $reply->id }}" role="row">
                                <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                                    <code class="text-sm font-semibold text-ink wrap-anywhere">/{{ $reply->shortcut }}</code>
                                </flux:table.cell>
                                <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal lg:max-w-0">
                                    <span class="block truncate text-sm text-ink-2" title="{{ $reply->body }}">{{ $reply->body }}</span>
                                </flux:table.cell>
                                <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                                    <span class="table-cards-label" aria-hidden="true">Setor</span>
                                    <span class="text-xs text-ink-3">{{ $reply->sector?->name ?? 'Todos os setores' }}</span>
                                </flux:table.cell>
                                <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! text-end whitespace-nowrap">
                                    <flux:button size="xs" variant="subtle" icon="pencil-square" wire:click="edit({{ $reply->id }})" aria-label="Editar /{{ $reply->shortcut }}" />
                                    <flux:button size="xs" variant="subtle" icon="trash" class="hover:text-danger! focus-visible:text-danger!" wire:click="delete({{ $reply->id }})" data-confirm="Apagar esta resposta rápida?" data-confirm-label="Apagar" data-confirm-tone="danger" aria-label="Apagar /{{ $reply->shortcut }}" />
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
    <flux:modal wire:model.self="showForm" variant="flyout" position="right" class="sheet w-full max-lg:max-w-none lg:max-w-[30rem]" data-testid="quick-reply-panel" :closable="false">
        <x-flyout-close />
        @if ($showForm)
            <form wire:submit="save" x-data="inboxModal" data-changes-only class="space-y-5">
                <flux:heading level="2" size="lg" id="quick-reply-title">{{ $editingId ? 'Editar resposta' : 'Nova resposta' }}</flux:heading>

                <flux:input label="Atalho" placeholder="preco" wire:model="shortcut" autofocus />
                <flux:select wire:model="sectorId" label="Setor">
                    <flux:select.option value="">Todos os setores</flux:select.option>
                    @foreach ($sectors as $sector)
                        <flux:select.option :value="$sector->id">{{ $sector->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="space-y-1">
                    <flux:textarea wire:model.live.debounce.400ms="body" rows="5" label="Texto" />
                    <x-char-counter :value="$body" :max="QuickReplies::MAX_BODY" />
                </div>
                <div class="space-y-1">
                    <p class="text-xs text-ink-3">Prévia</p>
                    <x-bubble-preview :text="$body" />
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
