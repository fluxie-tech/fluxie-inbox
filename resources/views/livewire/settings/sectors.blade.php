<x-settings-page route="configuracoes.setores" title="Setores" subtitle="Ativo aparece no menu e recebe tickets. Fora do menu não aparece no menu, mas continua recebendo transferências. Desativado não recebe nada novo; o histórico permanece. Só dá para apagar um setor sem uso. A lista segue a ordem do menu da Automação.">
    <div class="mt-6 space-y-5">
        <x-panel title="Novo setor">
            <form wire:submit="create($wire.newName)" class="flex flex-wrap items-start gap-2 p-4">
                <div class="min-w-48 flex-1">
                    <flux:input size="sm" wire:model="newName" label="Nome" placeholder="Ex.: Logística" maxlength="60" autocomplete="off" />
                </div>
                <flux:button type="submit" variant="primary" size="sm" icon="plus" class="sm:mt-6.5">Criar setor</flux:button>
            </form>
        </x-panel>

        <x-panel>
            <ul x-data="keepRowFocus" x-on:click="remember">
                @foreach ($sectors as $sector)
                    <li class="border-b border-line px-4 py-3 last:border-b-0" wire:key="sector-{{ $sector->id }}" wire:transition="sector-{{ $sector->id }}">
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="flex flex-col pointer-coarse:flex-row pointer-coarse:gap-5">
                                <flux:button size="xs" variant="subtle" icon="chevron-up" x-on:click="move({{ $sector->id }}, 'up')" data-move-id="{{ $sector->id }}" data-move-dir="up" aria-label="Subir {{ $sector->name }}" />
                                <flux:button size="xs" variant="subtle" icon="chevron-down" x-on:click="move({{ $sector->id }}, 'down')" data-move-id="{{ $sector->id }}" data-move-dir="down" aria-label="Descer {{ $sector->name }}" />
                            </div>

                            <div class="min-w-36 flex-1" x-data="inlineRename(@js($sector->name))">
                                <p x-show="! editing" class="flex items-center gap-1 text-sm font-semibold text-ink">
                                    <span class="me-1 tabular-nums text-xs text-ink-3">{{ $loop->iteration }}</span>
                                    <span class="truncate">{{ $sector->name }}</span>
                                    @if ($sector->status === \App\Enums\SectorStatus::DESATIVADO)
                                        <x-status-badge :tone="$sector->status->tone()">{{ $sector->status->label() }}</x-status-badge>
                                    @endif
                                    <span class="ms-1 text-xs font-normal text-ink-3">{{ $sector->users_count }} {{ $sector->users_count === 1 ? 'pessoa' : 'pessoas' }}</span>
                                    <flux:button size="xs" variant="subtle" icon="pencil-square" class="min-h-6! min-w-6!" x-on:click="start()" aria-label="Renomear {{ $sector->name }}" />
                                </p>
                                <form x-show="editing" x-cloak class="flex items-center gap-1" x-on:submit.prevent="save({{ $sector->id }})" x-on:keydown.escape="cancel(@js($sector->name))">
                                    <input x-ref="field" x-model="name" maxlength="60" aria-label="Novo nome de {{ $sector->name }}" class="min-w-0 flex-1 rounded-lg border border-line bg-surface px-2 py-1 text-sm text-ink">
                                    <flux:button type="submit" size="xs" variant="primary">Salvar</flux:button>
                                    <flux:button type="button" size="xs" variant="subtle" x-on:click="cancel(@js($sector->name))">Cancelar</flux:button>
                                </form>
                            </div>

                            <div class="w-44" wire:key="status-{{ $sector->id }}-{{ $refusals }}">
                                <flux:select size="sm" :value="$sector->status->value" wire:change="setStatus({{ $sector->id }}, $event.target.value)" aria-label="Estado de {{ $sector->name }}">
                                    @foreach ($statuses as $status)
                                        <flux:select.option :value="$status->value" :selected="$status === $sector->status">{{ $status->label() }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </div>

                            <flux:button size="xs" variant="subtle" icon="trash" class="hover:text-danger! focus-visible:text-danger!" wire:click="remove({{ $sector->id }})" data-confirm="Apagar o setor {{ $sector->name }}? Os tickets antigos continuam mostrando o nome." data-confirm-label="Apagar" data-confirm-tone="danger" aria-label="Apagar {{ $sector->name }}" />
                        </div>

                        @error('rename.'.$sector->id)
                            <p class="mt-2 text-xs text-danger" role="alert">{{ $message }}</p>
                        @enderror
                        @error('remove.'.$sector->id)
                            <p class="mt-2 text-xs text-danger" role="alert">{{ $message }}</p>
                        @enderror
                        @error('status.'.$sector->id)
                            <p class="mt-2 text-xs text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </li>
                @endforeach
            </ul>
        </x-panel>
    </div>
</x-settings-page>
