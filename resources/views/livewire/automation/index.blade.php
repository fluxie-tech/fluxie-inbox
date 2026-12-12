<section class="mx-auto w-full max-w-[120rem] max-lg:p-0 p-6">
    <x-desktop-only />

    <div class="space-y-6 max-lg:hidden">
    <x-page-header title="Automação" subtitle="A Automação conversa com o cliente no pré-atendimento e entrega o ticket à fila do setor. Cada número usa uma automação ativa.">
        <flux:button size="sm" variant="primary" icon="plus" wire:click="$set('showNew', true)">Nova automação</flux:button>
    </x-page-header>

    @if ($notice)
        <div class="rounded-xl border border-warn-line bg-warn-soft px-4 py-2 text-sm text-warn" role="status">{{ $notice }}</div>
    @endif

    @if ($showNew)
        <x-panel title="Nova automação">
            <form wire:submit="create" class="space-y-3 p-4">
                <flux:input label="Nome" wire:model="newName" maxlength="120" />
                <fieldset class="space-y-2">
                    <legend class="text-sm font-medium text-ink">Começar de</legend>
                    @foreach (collect($templates)->groupBy('group') as $group => $options)
                        <p class="pt-1 text-xs font-semibold uppercase tracking-wide text-ink-3" wire:key="template-group-{{ $group }}">{{ $group }}</p>
                        @foreach ($options as $option)
                            <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line p-3 text-sm has-[:checked]:border-accent" wire:key="template-{{ $option['key'] }}">
                                <input type="radio" class="mt-1" wire:model="template" value="{{ $option['key'] }}">
                                <span>
                                    <span class="block font-semibold text-ink">{{ $option['name'] }}</span>
                                    <span class="block text-xs text-ink-3">{{ $option['description'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    @endforeach
                </fieldset>
                @error('template')
                    <p class="text-xs text-danger" role="alert">{{ $message }}</p>
                @enderror
                <div class="flex gap-2">
                    <flux:button size="sm" type="submit" variant="primary">Criar</flux:button>
                    <flux:button size="sm" type="button" variant="subtle" wire:click="$set('showNew', false)">Cancelar</flux:button>
                </div>
            </form>
        </x-panel>
    @endif

    <x-panel title="Automações" :subtitle="$workflows->count().' '.($workflows->count() === 1 ? 'automação' : 'automações')">
        <ul class="space-y-3 p-4">
            @forelse ($workflows as $workflow)
                <li class="rounded-xl border border-line bg-surface p-4" wire:key="workflow-{{ $workflow->id }}">
                    {{-- basis-72: abaixo de ~18rem livres para o texto, as ações descem para baixo dele. --}}
                    <div class="flex flex-wrap items-start gap-x-4 gap-y-3">
                        <div class="min-w-0 grow basis-72 space-y-1">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="break-words text-sm font-semibold text-ink">{{ $workflow->name }}</span>
                                <x-status-badge :tone="['Ativo' => 'ok', 'Publicado' => 'accent', 'Rascunho' => 'neutral'][$states[$workflow->id]]">{{ $states[$workflow->id] }}</x-status-badge>
                            </p>
                            <p class="text-sm text-ink-2">{{ $triggers[$workflow->id] }}</p>
                            <p class="text-xs text-ink-3">
                                {{ $summaries[$workflow->id]['nodes'] }} {{ $summaries[$workflow->id]['nodes'] === 1 ? 'bloco' : 'blocos' }}@if ($summaries[$workflow->id]['sectors'] > 0) · {{ $summaries[$workflow->id]['sectors'] }} {{ $summaries[$workflow->id]['sectors'] === 1 ? 'setor' : 'setores' }}@endif
                                @if ($workflow->versions_count > 0) · versão {{ $workflow->versions->first()?->number }} publicada @endif
                                · editada {{ $workflow->updated_at?->timezone(config('app.display_timezone'))->format('d/m H:i') }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:button size="sm" icon="pencil-square" :href="route('automacao.editar', $workflow)" wire:navigate>Editar</flux:button>
                            <flux:button size="sm" variant="subtle" wire:click="toggle({{ $workflow->id }})">Versões ({{ $workflow->versions_count }})</flux:button>
                            <div class="flex flex-nowrap items-center gap-2">
                                <flux:button size="sm" variant="subtle" icon="document-duplicate" wire:click="duplicate({{ $workflow->id }})" aria-label="Duplicar {{ $workflow->name }}" />
                                <flux:button size="sm" variant="subtle" icon="trash" class="hover:text-danger! focus-visible:text-danger!" wire:click="delete({{ $workflow->id }})" data-confirm="Apagar a automação {{ $workflow->name }}?" data-confirm-label="Apagar" data-confirm-tone="danger" aria-label="Apagar {{ $workflow->name }}" />
                            </div>
                        </div>
                    </div>

                    {{-- sm (32; 44 no toque pelo app.css): "Ativar em ..." é ação de cartão, não de linha densa. --}}
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($channels as $channel)
                            @if ($channel->workflow_id === $workflow->id)
                                <flux:button size="sm" variant="primary" icon="check" class="h-auto! min-h-8 max-w-full whitespace-normal! text-start" wire:click="deactivate({{ $channel->id }})">Ativo em {{ $channel->name }}{{ $channel->phoneLabel() ? ' · '.$channel->phoneLabel() : '' }}</flux:button>
                            @else
                                <flux:button size="sm" class="h-auto! min-h-8 max-w-full whitespace-normal! text-start" wire:click="activate({{ $workflow->id }}, {{ $channel->id }})">
                                    Ativar em {{ $channel->name }}{{ $channel->phoneLabel() ? ' · '.$channel->phoneLabel() : '' }}@if ($channel->workflow_id !== null) (troca a atual) @endif
                                </flux:button>
                            @endif
                        @endforeach
                    </div>

                    @if ($expanded === $workflow->id)
                        <ul class="mt-3 divide-y divide-line rounded-lg border border-line">
                            @forelse ($workflow->versions as $version)
                                <li class="flex flex-wrap items-center gap-3 px-3 py-2 text-xs" wire:key="version-{{ $version->id }}">
                                    <span class="font-semibold text-ink">Versão {{ $version->number }}</span>
                                    <span class="flex-1 text-ink-3">{{ $version->published_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }} · {{ $version->publisher?->name ?? 'usuário removido' }}</span>
                                    <flux:button size="xs" variant="subtle" wire:click="restore({{ $workflow->id }}, {{ $version->id }})" data-confirm="Copiar a versão {{ $version->number }} para o rascunho? O rascunho atual será substituído." data-confirm-label="Copiar versão" data-confirm-tone="primary">Restaurar no rascunho</flux:button>
                                </li>
                            @empty
                                <li class="px-3 py-2 text-xs text-ink-3">Ainda não há versões publicadas.</li>
                            @endforelse
                        </ul>
                    @endif
                </li>
            @empty
                <li><x-empty-state icon="bolt" title="Nenhuma automação ainda." description="Crie a primeira a partir de um modelo." /></li>
            @endforelse
        </ul>
    </x-panel>
    </div>
</section>
