<section class="mx-auto w-full max-w-[120rem] space-y-4 max-lg:p-0 p-6">
    <x-page-header class="mb-6" title="Auditoria" subtitle="Trilha dos eventos de ticket: assumir, transferir, encerrar e mais. Nunca se edita nem se apaga.">
        <x-slot:tabs><x-audit-tabs active="tickets" /></x-slot:tabs>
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
        <flux:select wire:model.live="type" label="Ação">
            <flux:select.option value="">Todas</flux:select.option>
            @foreach ($types as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <x-skeleton-rows shape="table" :rows="8" wire:loading.delay wire:target="period,userId,type,page,gotoPage,nextPage,previousPage" class="overflow-hidden rounded-xl border border-line bg-surface" />

    {{-- Padrão `.table-cards` (docs/ui-botoes.md): abaixo de `lg` cada evento é um card; o protocolo, por último, vai ao canto do card. --}}
    <div data-panel wire:loading.remove.delay wire:target="period,userId,type,page,gotoPage,nextPage,previousPage" class="lg:overflow-hidden lg:rounded-xl lg:border lg:border-line lg:bg-surface">
        {{-- Sem eventos não há tabela: o estado vazio ocupa a largura do painel, inclusive no celular. --}}
        @if ($events->isEmpty())
            <x-empty-state icon="clipboard-document-list" title="Nenhum evento no período." description="Ajuste os filtros para ampliar a busca." />
        @else
        <flux:table role="table" aria-label="Eventos de tickets" class="table-cards w-full">
            <thead role="rowgroup" class="bg-canvas" data-flux-columns>
                <tr role="row">
                    <flux:table.column role="columnheader" class="lg:w-32 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Data e hora</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:w-44 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Usuário</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:w-44 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Ação</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Detalhe</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:w-32 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Ticket</span></flux:table.column>
                </tr>
            </thead>
            <flux:table.rows role="rowgroup">
                @foreach ($events as $event)
                    @php
                        $actor = $event->actor?->name ?? 'Sistema';
                        $detail = $timeline->detail($event);
                    @endphp
                    <flux:table.row wire:key="event-{{ $event->id }}" role="row">
                        <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="tabular-nums text-sm whitespace-nowrap text-ink-2">{{ $event->created_at->timezone(config()->string('app.display_timezone'))->format('d/m H:i') }}</span></flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="table-cards-label" aria-hidden="true">Usuário</span><span class="text-sm text-ink max-lg:font-medium lg:block lg:truncate" title="{{ $actor }}">{{ $actor }}</span></flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line! whitespace-normal"><x-status-badge tone="neutral" wrap>{{ \App\Support\TicketEventText::verb($event->type) }}</x-status-badge></flux:table.cell>
                        <flux:table.cell :data-empty="$detail === '' ? true : null" role="cell" class="lg:px-4! lg:py-[11px] border-line! whitespace-normal">
                            {{-- Detalhe de uma linha aparece direto; o que passa disso recolhe e abre pelo teclado (<details>). --}}
                            @if (mb_strlen($detail) > 70)
                                <x-disclosure title="Ver detalhe" :open="false" class="border-t-0!"><span class="text-sm break-words text-ink-2">{{ $detail }}</span></x-disclosure>
                            @else
                                <span class="text-sm break-words text-ink-2">{{ $detail }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!">
                            @if ($event->ticket?->protocol)
                                {{-- O Histórico só abre ticket encerrado; o aberto está na Fila. --}}
                                <a href="{{ $event->ticket->status === \App\Enums\TicketStatus::ENCERRADO ? route('historico', ['ticketId' => $event->ticket->id]) : route('inbox') }}" wire:navigate class="inline-flex min-h-6 items-center font-mono text-sm text-ink-2 underline-offset-2 hover:underline [@media(hover:none)]:min-h-11">{{ $event->ticket->protocol }}</a>
                            @else
                                <span class="text-sm text-ink-2">—</span>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
        @endif

        @if ($events->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $events->links() }}</div>
        @endif
    </div>
</section>
