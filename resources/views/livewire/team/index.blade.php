<section class="mx-auto w-full max-w-[120rem] space-y-4 max-lg:p-3 p-6" data-team-board x-data="teamBoard" wire:poll.60s data-team-tickets="{{ $openTickets->toJson() }}" data-team-away="{{ json_encode($awayIds) }}" data-team-ids="{{ json_encode($ids) }}">
    <x-page-header class="mb-6" title="Equipe" subtitle="Quem está online agora, em qual conversa, quanto tem em atendimento e como foi hoje." />

    {{-- Online agora muda ao vivo (presença no navegador, `teamPresence.counts()`); os outros três saem da mesma leitura da tabela e do relatório de hoje. --}}
    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Online agora">
            <span x-text="$store.teamPresence.counts().online">0</span>
            <x-slot:noteSlot><span x-cloak x-show="$store.teamPresence.counts().away > 0" x-text="$store.teamPresence.counts().away === 1 ? '1 ausente' : $store.teamPresence.counts().away + ' ausentes'"></span></x-slot:noteSlot>
        </x-stat>
        <x-stat label="Em atendimento" :value="$servingTotal" />
        <x-stat label="Fila sem responsável" :value="$queueCount" />
        <x-stat label="SLA cumprido hoje" :value="$slaToday === null ? '—' : number_format($slaToday, 1, ',', '.').'%'" />
    </dl>

    {{-- Padrão `.table-cards` (docs/ui-botoes.md): abaixo de `lg` cada pessoa é um card; o estado fica por último para ir ao canto do card. A carga e os números de hoje vêm do servidor; o estado (Online, Ausente, Offline) e a conversa vêm do navegador (`teamMember`). --}}
    <div data-panel class="lg:overflow-hidden lg:rounded-xl lg:border lg:border-line lg:bg-surface">
        <flux:table role="table" aria-label="Equipe" class="table-cards w-full">
            <thead role="rowgroup" class="bg-canvas" data-flux-columns>
                <tr role="row">
                    <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal lg:min-w-48"><span class="text-xs font-semibold text-ink-3">Pessoa</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal lg:min-w-28"><span class="text-xs font-semibold text-ink-3">Setor</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal lg:min-w-36"><span class="text-xs font-semibold text-ink-3">Em qual conversa</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Carga</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">1ª resposta hoje</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">SLA cumprido hoje</span></flux:table.column>
                    <flux:table.column role="columnheader" class="lg:px-3! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Estado</span></flux:table.column>
                </tr>
            </thead>
            <flux:table.rows role="rowgroup">
                @foreach ($members as $member)
                    @php
                        $stats = $today[$member->id] ?? null;
                        $sla = $stats['sla_percent'] ?? null;
                        $limit = $member->max_tickets;
                        $over = $limit && $member->serving_count > $limit;
                        $load = $limit ? min(100, (int) round($member->serving_count / $limit * 100)) : null;
                        $sectors = $member->sectors->pluck('name')->join(', ');
                    @endphp
                    <flux:table.row wire:key="team-member-{{ $member->id }}" data-team-member="{{ $member->id }}" x-data="teamMember({{ $member->id }})" role="row" class="relative">
                        <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                            <span class="flex min-w-0 items-center gap-3">
                                <span class="relative inline-flex flex-none">
                                    <x-avatar :src="$member->avatarUrl()" :name="$member->name" shape="round" size="sm" decorative />
                                    <span x-cloak x-show="state !== 'offline'" class="absolute -bottom-0.5 -end-0.5 size-2.5 rounded-full ring-2 ring-surface" x-bind:class="state === 'online' ? 'bg-ok' : 'bg-warn'" aria-hidden="true"></span>
                                </span>
                                <span class="min-w-0 text-sm font-semibold text-ink">{{ $member->name }}</span>
                            </span>
                        </flux:table.cell>
                        <flux:table.cell :data-empty="$sectors === '' ? true : null" role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal"><span class="table-cards-label" aria-hidden="true">Setor</span><span class="line-clamp-2 text-sm text-ink-2 lg:max-w-48" title="{{ $sectors }}">{{ $sectors }}</span></flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                            <span class="table-cards-label" aria-hidden="true">Conversa</span>
                            <span x-cloak x-show="state === 'offline'" class="text-sm text-ink-3">—</span>
                            <span x-cloak x-show="state !== 'offline'" class="text-sm text-ink-2">
                                <template x-if="where">
                                    <span>em <a x-bind:href="where.href" wire:navigate class="inline-flex min-h-6 items-center tabular-nums underline-offset-2 hover:underline [@media(hover:none)]:min-h-11" x-text="where.protocol"></a> <span x-text="'(' + where.contact + ')'"></span></span>
                                </template>
                                <span x-show="!where">na Fila</span>
                            </span>
                        </flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line! whitespace-normal">
                            <span class="table-cards-label" aria-hidden="true">Carga</span>
                            <span class="inline-flex min-w-20 flex-col gap-1 align-middle">
                                <span class="text-sm tabular-nums {{ $over ? 'font-medium text-warn' : 'text-ink-2' }}">{{ $limit ? $member->serving_count.' de '.$limit.($over ? ' (acima do limite)' : '') : $member->serving_count.' em atendimento' }}</span>
                                @if ($load !== null)
                                    <span class="block h-1 w-full overflow-hidden rounded-full bg-line" aria-hidden="true"><span class="block h-full rounded-full {{ $over ? 'bg-warn' : 'bg-accent' }}" style="width: {{ $load }}%"></span></span>
                                @endif
                            </span>
                        </flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line!"><span class="table-cards-label" aria-hidden="true">1ª resposta hoje</span><span class="text-sm tabular-nums text-ink-2">{{ \App\Livewire\Reports\Index::duration($stats['median_seconds'] ?? null) }}</span></flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line!">
                            <span class="table-cards-label" aria-hidden="true">SLA cumprido hoje</span>
                            @if ($sla === null)
                                <span class="text-sm text-ink-3">—</span>
                            @else
                                <span class="inline-flex min-w-20 flex-col gap-1 align-middle">
                                    <span class="text-sm tabular-nums text-ink-2">{{ number_format($sla, 1, ',', '.') }}%</span>
                                    <span class="block h-1 w-full overflow-hidden rounded-full bg-line" aria-hidden="true"><span class="block h-full rounded-full {{ $sla >= $target ? 'bg-ok' : 'bg-warn' }}" style="width: {{ round($sla) }}%"></span></span>
                                </span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell role="cell" class="lg:px-3! lg:py-[11px] border-line!">
                            <x-status-badge x-cloak x-show="state === 'online'" tone="ok">Online</x-status-badge>
                            <x-status-badge x-cloak x-show="state === 'away'" tone="warn">Ausente</x-status-badge>
                            <x-status-badge x-cloak x-show="state === 'offline'" tone="neutral">Offline</x-status-badge>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </div>
</section>
