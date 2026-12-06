{{-- Gaveta de Contatos: ficha de leitura; "Editar contato" troca para o formulário e salvar volta para cá. --}}
{{-- Coluna da altura útil do flyout (`min-h-dvh` menos o `p-8`): o rodapé desce ao fim com `mt-auto` e gruda com `sticky` em contato longo. --}}
<div wire:key="contact-card-full" data-testid="contact-sheet" class="flex min-h-[calc(100dvh-4rem)] flex-col gap-4 text-sm">
    <div class="flex items-center gap-3">
        <x-avatar :src="$contact->avatarUrl()" :name="$contact->label()" shape="round" size="lg" decorative />
        {{-- `pe-8`: o X do flyout é absoluto no canto e o nome longo não passa por baixo dele. --}}
        <div class="min-w-0 pe-8">
            <h2 class="text-base font-semibold break-words text-ink">{{ $contact->label() }}</h2>
            <p class="tabular-nums text-ink-2">{{ $contact->phoneLabel() }}</p>
        </div>
    </div>

    @php($rows = array_filter([
        'Apelido' => $contact->nickname,
        'E-mail' => $contact->email,
        'Empresa' => $contact->company,
        'Cargo' => $contact->job_title,
        'Outro telefone' => $contact->phone2,
        'Aniversário' => $contact->birthday?->format('d/m/Y'),
        'Endereço' => $contact->address,
    ], fn ($value) => $value !== null && $value !== ''))
    @if ($rows !== [] || $contact->urls || $contactTags->isNotEmpty())
        <dl class="space-y-2.5 rounded-xl border border-line p-4">
            @foreach ($rows as $label => $value)
                <div class="space-y-0.5">
                    <dt class="text-xs text-ink-3">{{ $label }}</dt>
                    <dd class="text-sm font-medium break-words whitespace-pre-line text-ink">{{ $value }}</dd>
                </div>
            @endforeach
            @if ($contact->urls)
                <div class="space-y-0.5">
                    <dt class="text-xs text-ink-3">Sites</dt>
                    @foreach ($contact->urls as $url)
                        <dd class="text-sm font-medium break-all"><a href="{{ $url }}" target="_blank" rel="noopener" class="inline-flex min-h-6 items-center text-accent-content underline-offset-2 hover:underline">{{ $url }}</a></dd>
                    @endforeach
                </div>
            @endif
            @if ($contactTags->isNotEmpty())
                <div class="space-y-0.5" data-testid="contact-sheet-tags">
                    <dt class="text-xs text-ink-3">Etiquetas</dt>
                    <dd class="flex flex-wrap items-center gap-1.5">
                        @foreach ($contactTags as $tag)
                            <x-tag-chip :tag="$tag" :title="$tag->name" wire:key="contact-tag-{{ $tag->id }}" />
                        @endforeach
                    </dd>
                </div>
            @endif
        </dl>
    @endif

    <section>
        <h3 class="text-xs font-bold tracking-wider text-ink-3 uppercase">Observações</h3>
        @if ($contact->notes)
            <p class="mt-1 text-sm break-words whitespace-pre-wrap text-ink">{{ $contact->notes }}</p>
        @else
            <p class="mt-1 text-xs text-ink-3">Nenhuma observação.</p>
        @endif
    </section>

    <section>
        <h3 class="text-xs font-bold tracking-wider text-ink-3 uppercase">Atendimentos anteriores</h3>
        <ul class="mt-2 space-y-2">
            @forelse ($history as $past)
                @php($link = $links[$past->id])
                <li wire:key="history-{{ $past->id }}">
                    <x-link-card :href="$link['href']" :title="$past->protocol">
                        <span class="block">{{ $past->opened_at->timezone($tz)->format('d/m/Y') }} · {{ $past->sector?->name ?? 'Fila geral' }}</span>
                        <span class="mt-1 flex flex-wrap items-center gap-1"><x-status-badge :status="$past->status" />@if ($past->closeReason)<x-status-badge tone="neutral">{{ $past->closeReason->name }}</x-status-badge>@endif</span>
                        @if ($past->close_summary)
                            <span class="mt-1 block">{{ $past->close_summary }}</span>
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
    </section>

    <div class="flex items-start justify-between gap-2 text-xs {{ $google['error'] ? 'text-danger' : 'text-ink-3' }}" @if ($google['error']) role="alert" @endif>
        <span>{{ $google['text'] }}</span>
        @if ($google['error'])
            <flux:button size="xs" variant="subtle" icon="arrow-path" wire:click="resync">Reenviar</flux:button>
        @endif
        @if ($canPullGoogle && ! $readonly)
            <flux:button size="xs" variant="subtle" icon="arrow-down-tray" wire:click="previewGoogle">Atualizar do Google</flux:button>
        @endif
    </div>

    {{-- Rodapé fixo da gaveta, no arranjo do painel da Inbox. `-bottom-8 -mx-8 -mb-8` acertam o `p-8` do `flux:modal` flyout. --}}
    <div data-testid="contact-actions" class="sticky -bottom-8 -mx-8 -mb-8 mt-auto bg-surface px-8 pt-1 pb-8">
        <flux:separator class="mb-3" />
        <flux:button.group>
            @include('livewire.contacts.chat-button', ['contact' => $contact, 'class' => 'flex-1', 'variant' => 'filled', 'size' => 'xs'])
            @unless ($readonly)
                <flux:button size="xs" variant="filled" icon="pencil-square" class="flex-1" wire:click="toggleEdit">Editar contato</flux:button>
            @endunless
        </flux:button.group>
    </div>
</div>
