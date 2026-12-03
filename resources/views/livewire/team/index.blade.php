<section class="mx-auto w-full max-w-[120rem] space-y-4 p-6" data-team-board>
    <x-page-header class="mb-6" title="Equipe" subtitle="Quem está online agora, em qual conversa e quantos atendimentos tem em aberto." />

    {{-- Um elemento oculto por conversa listada assina o canal de presença dela (sem anunciar); ao sair da lista, o destroy larga o canal. --}}
    @foreach ($tickets as $ticket)
        <span wire:key="team-watch-{{ $ticket->id }}" data-team-watch="{{ $ticket->id }}" data-protocol="{{ $ticket->protocol }}" data-contact="{{ $ticket->contact->label() }}" x-data="ticketViewers({{ $ticket->id }}, false)" hidden></span>
    @endforeach

    <ul data-panel class="divide-y divide-line overflow-hidden rounded-xl border border-line bg-surface" aria-label="Equipe">
        @foreach ($members as $member)
            <li wire:key="team-member-{{ $member->id }}" data-team-member="{{ $member->id }}" x-data="teamMember({{ $member->id }})" class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
                <span class="flex min-w-0 items-center gap-2">
                    <span class="size-2 shrink-0 rounded-full" x-bind:class="online ? 'bg-ok' : 'border border-ink-3'" aria-hidden="true"></span>
                    <span class="truncate text-sm font-semibold text-ink" title="{{ $member->name }}">{{ $member->name }}</span>
                    <span class="text-xs text-ink-3" x-text="online ? 'online' : 'offline'">offline</span>
                </span>
                <span x-cloak x-show="online" class="min-w-0 truncate text-sm text-ink-2">
                    <template x-if="where">
                        <span>em <a x-bind:href="where.href" wire:navigate class="inline-flex min-h-6 items-center tabular-nums underline-offset-2 hover:underline" x-text="where.protocol"></a> <span x-text="'(' + where.contact + ')'"></span></span>
                    </template>
                    <span x-show="!where">na Fila</span>
                </span>
                <span class="ms-auto text-sm tabular-nums text-ink-2">{{ $member->serving_count }} em atendimento</span>
            </li>
        @endforeach
    </ul>
</section>
