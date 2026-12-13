<x-settings-page route="configuracoes.usuarios" title="Usuários" subtitle="Quem atende, em quais setores, e quem pode transferir tickets.">
    <x-slot:actions>
        <flux:button variant="primary" size="sm" icon="plus" wire:click="newUser">Novo usuário</flux:button>
    </x-slot:actions>

    <div class="mt-6 space-y-5">
        @if ($showForm)
            <x-panel :title="$editingId ? 'Editar usuário' : 'Novo usuário'">
                <form wire:submit="save">
                    @if ($editing)
                        <div class="border-b border-line p-4">
                            <x-avatar-uploader model="photo" action="saveAvatar" :current="$editing->avatarUrl()" :name="$editing->name" shape="round">
                                @if ($editing->avatar_path)
                                    <flux:button size="sm" type="button" variant="ghost" icon="trash" class="hover:text-danger! focus-visible:text-danger!" wire:click="removeAvatar" data-confirm="Remover a foto de {{ $editing->name }}?" data-confirm-label="Remover" data-confirm-tone="danger">Remover</flux:button>
                                @endif
                            </x-avatar-uploader>
                        </div>
                    @endif

                    <div class="grid gap-4 p-4 md:grid-cols-2">
                        <div>
                            <flux:input wire:model="name" label="Nome" maxlength="120" />
                        </div>

                        <div>
                            <flux:input wire:model="email" type="email" label="E-mail" maxlength="255" />
                        </div>

                        <div>
                            <flux:select wire:model="role" label="Papel">
                                @foreach ($roles as $option)
                                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>

                        <div>
                            <flux:input wire:model="password" id="user-password" aria-describedby="user-password-rules user-password-error" error:name="none" type="password" :label="$editingId ? 'Nova senha (deixe em branco para manter)' : 'Senha'" autocomplete="new-password" />
                            <x-password-rules for="user-password" class="mt-2" :hide-when-blank="(bool) $editingId" :attempt="$attempt" />
                        </div>
                    </div>

                    <div class="border-t border-line px-4 py-3">
                        <flux:checkbox.group wire:model="sectorIds" label="Setores">
                            <div class="flex flex-wrap gap-4">
                                @foreach ($sectors as $sector)
                                    <flux:checkbox :value="$sector->id" :label="$sector->name" />
                                @endforeach
                            </div>
                        </flux:checkbox.group>
                        @error('sectorIds.*') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="border-t border-line px-4 py-3">
                        <flux:switch wire:model="canTransfer" label="Pode transferir e tomar tickets" />
                    </div>

                    @can('admin')
                        <div class="border-t border-line px-4 py-3">
                            <flux:input wire:model="maxTickets" type="number" inputmode="numeric" min="1" max="99" label="Atende até N conversas ao mesmo tempo" description="Só aparece na Equipe (ex.: 3 de 5). Vazio = sem limite; não bloqueia nada." class="max-w-40" />
                        </div>
                    @endcan

                    <div class="flex gap-2 border-t border-line px-4 py-3">
                        <flux:button type="submit" variant="primary" size="sm">Salvar</flux:button>
                        <flux:button type="button" size="sm" variant="ghost" wire:click="cancel">Cancelar</flux:button>
                    </div>
                </form>
            </x-panel>
        @endif

        {{-- Padrão `.table-cards` (docs/ui-botoes.md): abaixo de `lg` cada pessoa é um card (pessoa e ações na primeira linha). --}}
        <div data-panel class="lg:overflow-hidden lg:rounded-xl lg:border lg:border-line lg:bg-surface">
            <p class="mb-2 text-xs text-ink-3 lg:px-4 lg:pt-3 lg:mb-0">{{ $users->count() }} {{ $users->count() === 1 ? 'pessoa' : 'pessoas' }}</p>
            <flux:table role="table" aria-label="Equipe" class="table-cards w-full">
                <thead role="rowgroup" class="bg-canvas" data-flux-columns>
                    <tr role="row">
                        <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal lg:w-[34%]"><span class="text-xs font-semibold text-ink-3">Pessoa</span></flux:table.column>
                        <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal lg:min-w-32"><span class="text-xs font-semibold text-ink-3">Papel</span></flux:table.column>
                        <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal lg:min-w-40"><span class="text-xs font-semibold text-ink-3">Setores</span></flux:table.column>
                        <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Estado</span></flux:table.column>
                        <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="sr-only">Ações</span></flux:table.column>
                    </tr>
                </thead>
                <flux:table.rows role="rowgroup">
                    @foreach ($users as $user)
                        @php
                            $tickets = $user->open_tickets_count === 0
                                ? 'sem tickets abertos'
                                : $user->open_tickets_count.' '.($user->open_tickets_count === 1 ? 'ticket aberto' : 'tickets abertos');
                            $sectorNames = $user->sectors->pluck('name')->implode(', ');
                        @endphp
                        <flux:table.row wire:key="user-{{ $user->id }}" role="row">
                            <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                                <span class="flex min-w-0 items-center gap-3">
                                    <x-avatar :src="$user->avatarUrl()" :name="$user->name" shape="round" size="sm" decorative />
                                    <span class="min-w-0 flex-1">
                                        <span data-test="user-name" class="block text-sm wrap-anywhere font-semibold text-ink">{{ $user->name }}</span>
                                        <span class="block truncate text-xs text-ink-3" title="{{ $user->email }}">{{ $user->email }}</span>
                                    </span>
                                </span>
                            </flux:table.cell>
                            <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                                <span class="table-cards-label" aria-hidden="true">Papel</span>
                                <x-status-badge tone="neutral">{{ $user->role->label() }}</x-status-badge>
                            </flux:table.cell>
                            <flux:table.cell :data-empty="$sectorNames === '' ? true : null" role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                                <span class="table-cards-label" aria-hidden="true">Setores</span>
                                <span class="text-sm text-ink-2">{{ $sectorNames }}</span>
                            </flux:table.cell>
                            <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                                <span class="table-cards-label" aria-hidden="true">Estado</span>
                                <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <x-status-badge :tone="$user->active ? 'ok' : 'neutral'">{{ $user->active ? 'Ativo' : 'Inativo' }}</x-status-badge>
                                    <span class="text-xs text-ink-3">{{ $tickets }}</span>
                                </span>
                            </flux:table.cell>
                            <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! text-end">
                                @can('update', $user)
                                    <flux:dropdown align="end">
                                        <flux:button size="sm" variant="subtle" icon="ellipsis-horizontal" aria-label="Ações de {{ $user->name }}" data-testid="user-actions-{{ $user->id }}" />
                                        <flux:menu>
                                            <flux:menu.item icon="pencil-square" wire:click="edit({{ $user->id }})">Editar</flux:menu.item>
                                            @if ($user->active)
                                                @can('deactivate', $user)
                                                    <flux:menu.item variant="danger" wire:click="toggleActive({{ $user->id }})" data-confirm="Desativar {{ $user->name }}? A pessoa é desconectada agora{{ $user->open_tickets_count > 0 ? ' e os '.$user->open_tickets_count.' tickets abertos dela continuam atribuídos a ela até alguém reatribuir' : '' }}." data-confirm-label="Desativar" data-confirm-tone="danger">Desativar</flux:menu.item>
                                                @endcan
                                            @else
                                                <flux:menu.item wire:click="toggleActive({{ $user->id }})">Reativar</flux:menu.item>
                                            @endif
                                        </flux:menu>
                                    </flux:dropdown>
                                @endcan
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>
    </div>
</x-settings-page>
