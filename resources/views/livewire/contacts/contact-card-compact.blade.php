<div wire:key="contact-card-compact" class="contents text-sm">
    {{-- Um bloco só: a linha "Conversa" (as etiquetas do ticket) e a linha "Contato". --}}
    <x-disclosure title="Etiquetas" remember="tags" testid="details-tags">
    <div class="space-y-3">
        @if ($currentTicketId !== null)
            <livewire:inbox.ticket-tags :ticket-id="$currentTicketId" :readonly="$readonly" :key="'ticket-tags-'.$currentTicketId" />
        @endif
        @include('livewire.contacts.tags', ['rowLabel' => 'Contato'])
    </div>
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
                    <x-link-card :href="$link['href']" :title="$past->protocol" :wire:click="$link['select'] ? '$parent.select('.$past->id.')' : null">
                        <span class="block">{{ $past->opened_at->timezone($tz)->format('d/m/Y') }}@if ($link['mine']) · {{ $past->sector?->name ?? 'Fila geral' }}@endif</span>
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

    {{-- O telefone já está no cabeçalho da conversa; só o Histórico (somente leitura, sem esse cabeçalho) o mostra aqui. --}}
    <x-disclosure title="Contato" remember="contact" testid="details-contact">
    <dl class="space-y-2.5">
        @foreach (array_filter([
            'Nome' => $contact->label(),
            'Empresa' => $contact->company,
            'Cargo' => $contact->job_title,
            'Telefone' => $readonly ? $contact->phoneLabel() : null,
            'E-mail' => $contact->email,
        ], fn ($value) => $value !== null && $value !== '') as $label => $value)
            <div class="space-y-0.5">
                <dt class="text-xs text-ink-3">{{ $label }}</dt>
                <dd @class(['text-sm font-medium break-words text-ink', 'tabular-nums' => $label === 'Telefone'])>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
    @if ($canPullGoogle && ! $readonly)
        <div class="mt-2 flex justify-end">
            <flux:button size="xs" variant="subtle" icon="arrow-down-tray" wire:click="previewGoogle">Atualizar do Google</flux:button>
        </div>
    @endif
    </x-disclosure>

    @if ($google['error'])
        <div class="flex items-start justify-between gap-2 text-xs text-danger" role="alert">
            <span>{{ $google['text'] }}</span>
            <flux:button size="xs" variant="subtle" icon="arrow-path" wire:click="resync">Reenviar</flux:button>
        </div>
    @endif
</div>
