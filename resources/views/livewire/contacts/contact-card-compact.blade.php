{{-- Painel de detalhes, parte de cima: Contato (avatar, "cliente desde", linhas, Editar e Histórico) e Etiquetas da conversa. O Ticket e a Linha do tempo
     vêm do slot do `contact-card`, e o resto (Etiquetas do contato, Observações, Atendimentos anteriores) está em `contact-card-compact-more`: a ordem do DOM é a da tabulação. --}}
<div wire:key="contact-card-compact" class="contents text-sm">
    <x-disclosure title="Contato" remember="contact" testid="details-contact">
        <div class="flex items-center gap-3">
            <x-avatar :src="$contact->avatarUrl()" :name="$contact->label()" shape="round" size="xl" decorative class="[&>[data-flux-avatar]]:size-18 [&>[data-flux-avatar]]:text-2xl" />
            <div class="min-w-0">
                <p class="text-base font-semibold break-words text-ink">{{ $contact->label() }}</p>
                @if ($contact->created_at !== null)
                    <p class="text-xs text-ink-3">Cliente desde {{ $contact->created_at->timezone($tz)->locale('pt_BR')->translatedFormat('M/Y') }}</p>
                @endif
            </div>
        </div>
        <dl class="mt-3 space-y-2.5">
            @foreach (array_filter([
                'Empresa' => $contact->company,
                'Cargo' => $contact->job_title,
                'Telefone' => $contact->phoneLabel(),
                'E-mail' => $contact->email,
            ], fn ($value) => $value !== null && $value !== '') as $label => $value)
                <div class="space-y-0.5">
                    <dt class="text-xs text-ink-3">{{ $label }}</dt>
                    <dd @class(['text-sm font-medium break-words text-ink', 'tabular-nums' => $label === 'Telefone'])>{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        <div class="mt-3"><livewire:contacts.contact-phone :contact-id="$contact->id" :readonly="$readonly" :key="'phone-'.$contact->id" /></div>
        @if ($canPullGoogle && ! $readonly)
            <div class="mt-2 flex justify-end">
                <flux:button size="xs" variant="subtle" icon="arrow-down-tray" wire:click="previewGoogle">Atualizar do Google</flux:button>
            </div>
        @endif
        <div class="mt-3 flex gap-2">
            @unless ($readonly)
                <flux:button size="xs" variant="filled" icon="pencil-square" class="flex-1" wire:click="toggleEdit">Editar contato</flux:button>
            @endunless
            {{-- O Histórico filtrado pelo contato (só os encerrados que o usuário pode ver), com ou sem atendimentos anteriores. --}}
            <flux:button size="xs" variant="filled" icon="clock" class="flex-1" :href="route('historico', ['contactId' => $contact->id])" wire:navigate>Histórico</flux:button>
        </div>
    </x-disclosure>

    @if ($google['error'])
        <div class="flex items-start justify-between gap-2 text-xs text-danger" role="alert">
            <span>{{ $google['text'] }}</span>
            <flux:button size="xs" variant="subtle" icon="arrow-path" wire:click="resync">Reenviar</flux:button>
        </div>
    @endif

    @if ($currentTicketId !== null)
        <x-disclosure title="Etiquetas da conversa" remember="ticket-tags" testid="details-ticket-tags">
            <livewire:inbox.ticket-tags :ticket-id="$currentTicketId" :readonly="$readonly" :key="'ticket-tags-'.$currentTicketId" />
        </x-disclosure>
    @endif
</div>
