<section class="mx-auto w-full max-w-[120rem] space-y-4 max-lg:p-0 p-6">
    <x-page-header class="mb-6" title="Auditoria" subtitle="Eventos do sistema: acesso, usuários, backup e restauração e configurações. Nunca se edita; os registros ficam por 365 dias.">
        <x-slot:tabs><x-audit-tabs active="sistema" /></x-slot:tabs>
    </x-page-header>

    <div class="grid gap-3 sm:grid-cols-3">
        <flux:select wire:model.live="period" label="Período">
            @foreach (\App\Livewire\Audit\SystemLog::PERIODS as $value => $label)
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

    <x-loading-region target="period,userId,group,page,gotoPage,nextPage,previousPage" class="min-h-[22rem]">
        <x-slot:skeleton><x-skeleton-rows shape="table" :rows="14" class="lg:rounded-xl lg:border lg:border-line lg:bg-surface" /></x-slot:skeleton>

    {{-- Padrão `.table-cards` (docs/ui-botoes.md): abaixo de `lg` cada registro é um card. Código e IP só viram coluna a partir de 1440 px (90rem): antes disso o Detalhe ficaria estreito demais. --}}
    <div data-panel class="lg:overflow-hidden lg:rounded-xl lg:border lg:border-line lg:bg-surface">
        {{-- Sem eventos não há tabela: o estado vazio ocupa a largura do painel, inclusive no celular. --}}
        @if ($logs->isEmpty())
            <x-empty-state title="Nenhum evento no período." description="Ajuste os filtros para ampliar a busca." />
        @else
        <flux:table role="table" aria-label="Eventos do sistema" class="table-cards w-full">
            <thead role="rowgroup" class="bg-canvas" data-flux-columns>
                <tr role="row">
                    <flux:table.column role="columnheader" class="lg:w-30 lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Data e hora</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:w-26 xl:w-32 lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Usuário</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:w-42 xl:w-50 lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Ação</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:w-53 lg:max-[90rem]:hidden lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Código</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Detalhe</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:w-33 lg:max-[90rem]:hidden lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">IP</span></flux:table.column>
                </tr>
            </thead>
            <flux:table.rows role="rowgroup">
                @foreach ($logs as $log)
                    @php
                        $name = \App\Enums\AuditAction::tryFrom($log->action)?->label() ?? $log->action;
                        $actor = \App\Support\AuditLogText::actor($log);
                        $detail = \App\Support\AuditLogText::detail($log);
                        $at = $log->created_at->timezone(config()->string('app.display_timezone'));
                    @endphp
                    <flux:table.row wire:key="log-{{ $log->id }}" role="row">
                        {{-- Com o período de 1 ano o dia e o mês se repetem: o ano aparece quando não é o corrente. --}}
                        <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal"><span class="tabular-nums text-sm text-ink-2">{{ $at->format($at->isCurrentYear() ? 'd/m H:i' : 'd/m/Y H:i') }}</span></flux:table.cell>
                        {{-- O e-mail fica à vista no card e, na tabela, no `title` e para o leitor de tela. --}}
                        <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal"><span class="table-cards-label" aria-hidden="true">Usuário</span><span class="relative text-sm text-ink break-words max-lg:font-medium" title="{{ $log->actor_label }}">{{ $actor['name'] }}@if ($actor['email'] !== null) <span class="text-xs font-normal break-all text-ink-3 lg:sr-only">{{ $actor['email'] }}</span>@endif</span></flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal"><x-audit-action :code="$log->action" :name="$name" /></flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal lg:max-[90rem]:hidden"><span class="table-cards-label" aria-hidden="true">Código</span><span class="font-mono text-xs break-words text-ink-2">{{ $log->action }}</span></flux:table.cell>
                        <flux:table.cell :data-empty="$detail === '' ? true : null" role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal"><x-audit-detail class="lg:max-[90rem]:block" :detail="$detail" :code="$log->action" :ip="$log->ip ?? '—'" /></flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal lg:max-[90rem]:hidden"><span class="inline-block font-mono text-xs break-all text-ink-2 max-lg:max-w-44 max-lg:text-right">{{ $log->ip ?? '—' }}</span></flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
        @endif

        @if ($logs->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $logs->links() }}</div>
        @endif
    </div>
    </x-loading-region>
</section>
