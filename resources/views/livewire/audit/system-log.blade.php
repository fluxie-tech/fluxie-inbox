<section class="mx-auto w-full max-w-[120rem] space-y-4 max-lg:p-0 p-6">
    <x-page-header class="mb-6" title="Auditoria" subtitle="Eventos do sistema: acesso, usuários, backup e restauração e configurações. Nunca se edita; os registros ficam por 365 dias.">
        <x-slot:tabs><x-audit-tabs active="sistema" /></x-slot:tabs>
    </x-page-header>

    <div class="grid gap-3 sm:grid-cols-3">
        <flux:select wire:model.live="period" label="Período">
            @foreach (\App\Livewire\Audit\Index::PERIODS as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="userId" label="Usuário">
            <flux:select.option value="">Todos</flux:select.option>
            @foreach ($users as $user)
                <flux:select.option :value="$user->id">{{ $user->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="group" label="Grupo">
            <flux:select.option value="">Todos</flux:select.option>
            @foreach ($groups as $name)
                <flux:select.option :value="$name">{{ $name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    {{-- Padrão `.table-cards` (docs/ui-botoes.md): abaixo de `lg` cada registro é um card. --}}
    <div data-panel class="lg:overflow-hidden lg:rounded-xl lg:border lg:border-line lg:bg-surface">
        {{-- Sem eventos não há tabela: o estado vazio ocupa a largura do painel, inclusive no celular. --}}
        @if ($logs->isEmpty())
            <x-empty-state icon="clipboard-document-list" title="Nenhum evento no período." description="Ajuste os filtros para ampliar a busca." />
        @else
        <flux:table role="table" aria-label="Eventos do sistema" class="table-cards w-full">
            <thead role="rowgroup" class="bg-canvas" data-flux-columns>
                <tr role="row">
                    <flux:table.column role="columnheader" class="lg:w-32 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Data e hora</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:w-36 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Grupo</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:w-52 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Ação</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">O que aconteceu</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:w-36 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">IP</span></flux:table.column>
                </tr>
            </thead>
            <flux:table.rows role="rowgroup">
                @foreach ($logs as $log)
                    @php
                        $action = \App\Enums\AuditAction::tryFrom($log->action);
                        $sentence = \App\Support\AuditLogText::sentence($log);
                    @endphp
                    <flux:table.row wire:key="log-{{ $log->id }}" role="row">
                        <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="tabular-nums text-sm whitespace-nowrap text-ink-2">{{ $log->created_at->timezone(config()->string('app.display_timezone'))->format('d/m H:i') }}</span></flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line! whitespace-normal">
                            @if ($action)
                                <x-status-badge :tone="$action->group() === 'Segurança' ? 'warn' : 'neutral'" wrap>{{ $action->group() }}</x-status-badge>
                            @else
                                <span class="text-sm text-ink-2">—</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line! whitespace-normal"><span class="table-cards-label" aria-hidden="true">Ação</span><span class="text-sm text-ink max-lg:font-medium">{{ $action?->label() ?? $log->action }}</span></flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line! whitespace-normal">
                            {{-- Frase de uma linha aparece direto; a que passa disso recolhe e abre pelo teclado (<details>). --}}
                            @if (mb_strlen($sentence) > 70)
                                <x-disclosure title="Ver detalhe" :open="false" class="border-t-0!"><span class="text-sm break-words text-ink-2">{{ $sentence }}</span></x-disclosure>
                            @else
                                <span class="text-sm break-words text-ink-2">{{ $sentence }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="font-mono text-sm text-ink-2">{{ $log->ip ?? '—' }}</span></flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
        @endif

        @if ($logs->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $logs->links() }}</div>
        @endif
    </div>
</section>
