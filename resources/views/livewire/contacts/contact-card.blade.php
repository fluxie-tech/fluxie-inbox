{{-- Compacto (Inbox): a raiz e o resumo não geram caixa (`contents`), para o rodapé `sticky` grudar no fim do `aside` de rolagem. --}}
<div @class(['contents' => $compact && ! $editing]) x-data="focusTagPicker" data-focus-target="[data-testid=contact-tags] input[role=combobox]" x-on:tag-removed.self="focus">
@php($tz = config()->string('app.display_timezone'))
@if ($compact && ! $editing)
    @include('livewire.contacts.contact-card-compact')
@elseif (! $compact && ! $editing)
    @include('livewire.contacts.contact-card-full')
@else
{{-- `inboxModal` com `data-changes-only`: Esc, clique fora e arrastar não descartam o que foi alterado; só Cancelar e o X fecham. No painel da Inbox (sem diálogo) o hook não faz nada. --}}
<form wire:key="contact-card-form" wire:submit="save" x-data="inboxModal" data-changes-only class="space-y-3 text-sm">
    <div>
        <h2 id="contact-edit-title" class="text-xs font-semibold text-ink-3">Contato</h2>
        <p class="mt-1 tabular-nums text-ink">{{ $contact->phoneLabel() }}</p>
    </div>

    <flux:input size="sm" label="Nome" wire:model="form.name" />
    <flux:input size="sm" label="Apelido (só no sistema)" wire:model="form.nickname" />
    <flux:input size="sm" label="Empresa" wire:model="form.company" />
    <flux:input size="sm" label="Cargo" wire:model="form.jobTitle" />
    <flux:input size="sm" type="email" label="E-mail" wire:model="form.email" />
    <flux:input size="sm" label="Outro telefone" wire:model="form.phone2" />
    <flux:input size="sm" type="date" label="Aniversário" wire:model="form.birthday" />
    <flux:textarea rows="2" label="Endereço" wire:model="form.address" />
    <flux:textarea rows="3" label="Observações" wire:model="form.notes" />

    <div class="space-y-2">
        <p class="text-xs font-medium text-ink-2">Sites</p>
        @foreach ($form->urls as $index => $url)
            <div class="flex items-start gap-2" wire:key="url-{{ $contactId }}-{{ $index }}">
                <div class="flex-1">
                    <flux:input size="sm" placeholder="https://" wire:model="form.urls.{{ $index }}" aria-label="Site {{ $index + 1 }}" />
                    @error('form.urls.'.$index)
                        <p class="mt-1 text-xs text-danger" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <flux:button size="sm" variant="subtle" icon="x-mark" wire:click="removeUrl({{ $index }})" aria-label="Remover site {{ $index + 1 }}" />
            </div>
        @endforeach
        @if (count($form->urls) < \App\Livewire\Forms\ContactForm::MAX_URLS)
            <flux:button size="xs" variant="subtle" icon="plus" wire:click="addUrl">Adicionar site</flux:button>
        @endif
        @error('form.urls')
            <p class="text-xs text-danger" role="alert">{{ $message }}</p>
        @enderror
    </div>

    @include('livewire.contacts.tags')

    <p role="status" x-text="warning" class="text-sm text-warn empty:hidden"></p>
    <flux:button type="submit" size="sm" variant="primary" class="w-full">Salvar contato</flux:button>
    <flux:button type="button" size="sm" variant="subtle" class="w-full" wire:click="toggleEdit">Cancelar</flux:button>

    <div class="flex items-start justify-between gap-2 border-t border-line pt-3 text-xs {{ $google['error'] ? 'text-danger' : 'text-ink-3' }}" @if ($google['error']) role="alert" @endif>
        <span>{{ $google['text'] }}</span>
        @if ($google['error'])
            <flux:button size="xs" variant="subtle" icon="arrow-path" wire:click="resync">Reenviar</flux:button>
        @endif
        @if ($canPullGoogle && ! $readonly)
            <flux:button size="xs" variant="subtle" icon="arrow-down-tray" type="button" wire:click="previewGoogle">Atualizar do Google</flux:button>
        @endif
    </div>
</form>
@endif
{{-- Slot do `ticket-details` (Ticket e Linha do tempo) uma vez só, filho direto da raiz e fora dos ramos: o morph do Livewire só preserva o conteúdo se o marcador não muda de posição entre os modos. No compacto ele fica entre a parte de cima (Contato, Etiquetas da conversa) e a de baixo. --}}
{{ $slot }}
@if ($compact && ! $editing)
    @include('livewire.contacts.contact-card-compact-more')
@endif
@if ($compact && ! $editing && $canChat)
    {{-- Rodapé fixo do painel (só o Conversar, com o ticket encerrado): separador e grupo de botões do Flux. `-bottom-4 -mx-4 -mb-4` acertam o `p-4` do
         `aside` (ticket-details); `mt-auto` o leva ao fim do painel quando há pouco conteúdo. Depois do slot e da parte de baixo, para a ordem do DOM ser a da tela. --}}
    <div data-testid="contact-actions" class="sticky -bottom-4 -mx-4 -mb-4 mt-auto bg-surface px-4 pt-1 pb-4">
        <flux:separator class="mb-3" />
        <flux:button.group>
            @include('livewire.contacts.chat-button', ['contact' => $contact, 'class' => 'flex-1', 'variant' => 'filled', 'size' => 'xs'])
        </flux:button.group>
    </div>
@endif
@if ($canPullGoogle && ! $readonly)
    <flux:modal name="google-pull-{{ $contactId }}" class="w-full max-w-lg">
        <div class="space-y-4">
            <flux:heading size="lg">Atualizar do Google</flux:heading>
            <p class="text-sm text-ink-2">O cadastro do Google vai por cima do que está aqui:</p>
            <dl class="space-y-2.5">
                @foreach ($googleChanges as $change)
                    <div class="space-y-0.5" wire:key="google-change-{{ $loop->index }}">
                        <dt class="text-xs text-ink-3">{{ $change['label'] }}</dt>
                        <dd class="text-sm break-words whitespace-pre-line text-ink">{{ $change['before'] }} → {{ $change['after'] }}</dd>
                    </div>
                @endforeach
            </dl>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button size="sm" variant="subtle">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button size="sm" variant="primary" wire:click="confirmGoogle">Confirmar</flux:button>
            </div>
        </div>
    </flux:modal>
@endif
</div>
