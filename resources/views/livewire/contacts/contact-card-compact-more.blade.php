{{-- Painel de detalhes, parte de baixo (depois do Ticket, que vem do slot): Etiquetas do contato, Observações e Atendimentos anteriores. --}}
<div wire:key="contact-card-compact-more" class="contents text-sm">
    <x-disclosure title="Etiquetas do contato" remember="contact-tags" testid="details-contact-tags">
        @include('livewire.contacts.tags', ['bare' => true])
    </x-disclosure>

    <x-disclosure :title="'Observações ('.($contact->notes ? 1 : 0).')'" :open="false" remember="notes" testid="details-notes">
        @if ($contact->notes)
            <p class="text-xs break-words whitespace-pre-wrap text-ink">{{ $contact->notes }}</p>
        @else
            <p class="text-xs text-ink-3">Nenhuma observação.</p>
        @endif
    </x-disclosure>

    <x-disclosure :title="'Atendimentos anteriores ('.$historyTotal.')'" :open="true" remember="history" testid="details-history">
        <ul class="space-y-2">
            @forelse ($history as $past)
                @php($link = $links[$past->id])
                @php($closed = $past->status === \App\Enums\TicketStatus::ENCERRADO)
                @php($otherNumber = $currentChannelId !== null && $past->channel_id !== $currentChannelId)
                @php($number = $past->channel?->phoneLabel() ?? $past->channel?->name ?? '')
                <li wire:key="history-{{ $past->id }}">
                    {{-- Encerrado na Fila: a folha do atendimento anterior abre na hora por cima da conversa (`modal-open` baixa o foco preso da folha de detalhes) e o componente lê o ticket. --}}
                    <x-link-card :href="$link['href']" :title="$past->protocol" :wire:click="$link['select'] ? '$parent.select('.$past->id.')' : ($link['preview'] ? '$dispatch(\'previous-ticket\', { id: '.$past->id.' })' : null)" :x-on:click="$link['preview'] ? '$dispatch(\'modal-open\'); $dispatch(\'modal-show\', { name: \'previous-ticket\' })' : null">
                        <span class="block">{{ $past->opened_at->timezone($tz)->format('d/m/Y') }}@if ($link['mine']) · {{ $past->sector?->name ?? 'Fila geral' }}@endif</span>
                        {{-- Só para quem lê aquele ticket (ver `attendants` em ContactCardData). --}}
                        @if ($attendants[$past->id] !== null)
                            <span class="block">Atendido por {{ $attendants[$past->id] }}</span>
                        @endif
                        @if (! $closed && $otherNumber)
                            <span class="block font-semibold text-warn">também tem ticket aberto no número {{ $number }} ({{ $past->status->label() }})</span>
                        @else
                            <span class="mt-1 flex flex-wrap items-center gap-1"><x-status-badge :status="$past->status" />@if ($past->closeReason)<x-status-badge tone="neutral">{{ $past->closeReason->name }}</x-status-badge>@endif @if ($otherNumber)<span>· número {{ $number }}</span>@endif</span>
                        @endif
                    </x-link-card>
                </li>
            @empty
                <li class="text-xs text-ink-3">Nenhum atendimento ainda.</li>
            @endforelse
        </ul>
        @if ($hasMore)
            <x-history-link :contact="$contact" />
        @endif
    </x-disclosure>
</div>
