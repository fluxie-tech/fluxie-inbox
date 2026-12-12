<section class="mx-auto grid w-full max-w-[120rem] grid-cols-[minmax(0,1fr)] gap-6 max-lg:p-0 p-6">
    <div>
        <x-page-header title="Contatos" subtitle="Quem fala com a empresa. Edite o nome e os dados; contatos editados vão para o Google Contatos.">
            <flux:button size="sm" variant="primary" icon="plus" wire:click="$toggle('showNew')">Novo contato</flux:button>
        </x-page-header>

        @if ($showNew)
            <form wire:key="contacts-new" wire:submit="createContact" class="mt-4 grid gap-3 rounded-[14px] border border-line bg-surface p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-start">
                <flux:input label="Telefone" placeholder="(16) 99752-4950" wire:model="newPhone" />
                <flux:input label="Nome" wire:model="newName" />
                <flux:button size="sm" type="submit" variant="primary" class="sm:mt-6.5">Cadastrar</flux:button>
            </form>
        @endif

        @if ($notice !== '')
            <flux:callout wire:key="contacts-notice" class="mt-4" icon="information-circle" variant="warning" :text="$notice" />
        @endif

        <div wire:key="contacts-search" class="mt-4 flex flex-col gap-3 sm:flex-row">
            {{-- Abaixo de sm o texto longo sai cortado no meio: o placeholder é mais curto (Alpine escolhe pela largura). --}}
            <flux:input size="sm" icon="magnifying-glass" aria-label="Buscar contatos" placeholder="Buscar por nome, telefone, e-mail ou empresa" x-data="responsivePlaceholder" x-bind:placeholder="placeholder" data-long="Buscar por nome, telefone, e-mail ou empresa" data-short="Buscar contatos" wire:model.live.debounce.300ms="search" clearable class="sm:flex-1" />
            @if ($tags->isNotEmpty())
                <div class="sm:w-80 sm:flex-none">
                    <x-tag-picker :tags="$tags" label="Filtrar por etiqueta" model="tagId" :selected="$tagId" placeholder="Todas as etiquetas" />
                </div>
            @endif
        </div>

        <x-loading-region target="search,page,gotoPage,nextPage,previousPage" busy="select" class="mt-4 min-h-[17rem]">
        <x-slot:skeleton><x-skeleton-rows shape="table" :rows="8" class="lg:rounded-xl lg:border lg:border-line lg:bg-surface" /></x-slot:skeleton>

        {{-- Padrão `.table-cards` (docs/ui-botoes.md): abaixo de `lg` cada linha é um card. Células com `lg:px-4!`: o Flux zera o padding da primeira e da última coluna, e aqui a tabela fica dentro do cartão. --}}
        <div class="lg:overflow-hidden lg:rounded-xl lg:border lg:border-line lg:bg-surface">
            {{-- Sem contatos não há tabela: um <td> dentro do card do .table-cards sai deslocado. --}}
            @if ($contacts->isEmpty())
                @if ($search === '' && $tagId === null)
                    <x-empty-state icon="users" title="Nenhum contato ainda" description="Os contatos aparecem aqui quando alguém escreve para a empresa, ou você pode cadastrar o primeiro.">
                        {{-- O "Novo contato" é o do cabeçalho: um botão primário só na tela. --}}
                        @can('admin')
                            <x-slot:action>
                                <flux:button size="sm" icon="link" :href="route('configuracoes.google')" wire:navigate>Conectar Google Contatos</flux:button>
                            </x-slot:action>
                        @endcan
                    </x-empty-state>
                @else
                    <x-empty-state icon="users" title="Nenhum contato encontrado." description="Tente outro nome ou telefone." />
                @endif
            @else
            <flux:table data-testid="contacts-table" role="table" class="table-cards w-full lg:min-w-[52rem]">
                {{-- <thead> à mão: o flux:table.columns não repassa atributos ao <tr>, e o `role="row"` precisa estar nele. --}}
                <thead role="rowgroup" class="bg-canvas" data-flux-columns>
                    <tr role="row">
                        <flux:table.column role="columnheader" class="lg:px-4! border-line!"><span class="text-xs font-semibold text-ink-3">Contato</span></flux:table.column>
                        <flux:table.column role="columnheader" class="w-40 lg:px-4! border-line!"><span class="text-xs font-semibold text-ink-3">Telefone</span></flux:table.column>
                        <flux:table.column role="columnheader" class="w-60 lg:px-4! border-line!"><span class="text-xs font-semibold text-ink-3">Etiquetas</span></flux:table.column>
                        <flux:table.column role="columnheader" class="w-44 lg:px-4! border-line!"><span class="text-xs font-semibold text-ink-3">Último atendimento</span></flux:table.column>
                        <flux:table.column role="columnheader" class="relative lg:w-44 lg:px-4! border-line!"><span class="sr-only">Ações</span></flux:table.column>
                    </tr>
                </thead>
                <flux:table.rows role="rowgroup">
                    @foreach ($contacts as $contact)
                        <flux:table.row wire:key="contact-{{ $contact->id }}" role="row" class="relative has-data-loading:pointer-events-none has-data-loading:opacity-60 hover:bg-muted {{ $selectedId === $contact->id ? 'bg-muted' : '' }}">
                            <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!">
                                {{-- Área de clique esticada: o ::after cobre a linha toda, então qualquer ponto dela abre a ficha. --}}
                                <button type="button" wire:click="select({{ $contact->id }})" class="flex min-h-9 w-full min-w-0 items-center gap-3 text-start after:absolute after:inset-0 [@media(hover:none)]:min-h-11">
                                    <x-avatar :src="$contact->avatarUrl()" :name="$contact->label()" shape="round" size="sm" decorative />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-ink" title="{{ $contact->label() }}">{{ $contact->label() }}</span>
                                        @if ($contact->company)
                                            <span class="block truncate text-xs text-ink-3" title="{{ $contact->company }}">{{ $contact->company }}</span>
                                        @endif
                                    </span>
                                </button>
                            </flux:table.cell>
                            <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="table-cards-label" aria-hidden="true">Telefone</span><span class="tabular-nums text-xs text-ink-2">{{ $contact->phoneLabel() }}</span></flux:table.cell>
                            <flux:table.cell role="cell" :data-empty="$contact->tags->isEmpty() ? true : null" class="relative z-10 lg:px-4! lg:py-[11px] border-line!">
                                <x-contact-chips :contact="$contact" testid="contact-chip" />
                            </flux:table.cell>
                            <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!">
                                <span class="table-cards-label" aria-hidden="true">Último atendimento</span><span class="text-xs text-ink-2">{{ $contact->has_open_ticket ? 'Em atendimento' : ($contact->last_closed_at ? \Illuminate\Support\Carbon::parse($contact->last_closed_at, 'UTC')->timezone(config()->string('app.display_timezone'))->format('d/m/Y') : 'Sem atendimento') }}</span>
                            </flux:table.cell>
                            <flux:table.cell role="cell" class="relative z-10 lg:px-4! lg:py-[11px] border-line!">
                                <div class="flex items-center justify-end gap-2">
                                    @include('livewire.contacts.chat-button', ['contact' => $contact, 'iconOnly' => true])
                                    <flux:icon.chevron-right class="size-3.5 text-ink-3" aria-hidden="true" />
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
            @endif
            @if ($contacts->hasPages())
                <div class="py-3 lg:border-t lg:border-line lg:px-4">{{ $contacts->links() }}</div>
            @endif
        </div>
        </x-loading-region>
    </div>

    {{-- A ficha abre numa gaveta lateral de 480 px (a lista fica com a largura toda); abaixo de `lg` ocupa a tela inteira (`sheet-full`: o voltar do sistema a fecha, sheet-history.js). --}}
    {{-- Sem `.live`: o servidor abre a ficha (`select`) e o modal, ao abrir, mandava um segundo pedido só para repetir o valor. O fechar avisa o servidor à mão, enquanto há contato escolhido: o `wire:model.self` já pôs `showCard` em falso aqui, então só `selectedId` mostra que o servidor ainda não soube (`updatedShowCard` o zera e a URL volta limpa). --}}
    <flux:modal wire:model.self="showCard" x-on:close="$wire.selectedId !== null && $wire.$set('showCard', false)" variant="flyout" position="right" class="sheet-full w-full max-lg:max-w-none max-lg:p-4 lg:max-w-[30rem]" data-testid="contact-drawer" :closable="false">
        <x-flyout-close />
        @if ($selectedId)
            <livewire:contacts.contact-card :contact-id="$selectedId" :key="'contact-'.$selectedId" />
        @endif
    </flux:modal>

    <livewire:inbox.new-conversation defer :key="'new-conversation'" />
</section>
