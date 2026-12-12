{{-- Janela "Nova conversa": contato (da lista ou telefone novo), canal, setor e a primeira mensagem. Ver App\Actions\Inbox\StartConversation. --}}
{{-- `absolute`: a raiz fica fora do fluxo, senão vira uma célula a mais na grade do Inbox e empurra os detalhes para baixo da fila. --}}
<div class="absolute">
    {{-- Reexecuta o pedido de abrir feito antes da carga (resources/js/new-conversation-replay.js). Filho, não a raiz: nó novo é sempre iniciado pelo Alpine. --}}
    <div hidden x-data="newConversationReplay($wire)"></div>
    <flux:modal name="new-conversation" class="w-[440px] max-w-[calc(100vw-2rem)] inbox-modal sheet">
        <form wire:submit="submit" x-data="inboxModal" class="space-y-4">
            <div>
                <flux:heading level="2" size="lg" id="new-conversation-title">Nova conversa</flux:heading>
                <flux:subheading>O ticket nasce com a primeira mensagem e fica com você.</flux:subheading>
            </div>

            @if ($contact)
                <div class="flex items-center gap-3 rounded-lg border border-line bg-canvas px-3 py-2" data-testid="picked-contact">
                    <x-avatar :src="$contact->avatarUrl()" :name="$contact->label()" shape="round" size="lg" decorative />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold text-ink">{{ $contact->label() }}</span>
                        <span class="block truncate text-xs text-ink-3">{{ $contact->phoneLabel() }}</span>
                    </span>
                    <flux:button type="button" size="xs" variant="subtle" wire:click="clearContact">Trocar</flux:button>
                </div>
            @else
                <flux:input wire:model.live.debounce.300ms="search" autofocus icon="magnifying-glass" placeholder="Buscar contato por nome, telefone ou e-mail" maxlength="100" />

                @if ($matches->isNotEmpty())
                    <ul class="divide-y divide-line overflow-hidden rounded-lg border border-line" aria-label="Contatos">
                        @foreach ($matches as $match)
                            <li wire:key="match-{{ $match->id }}">
                                <button type="button" wire:click="pick({{ $match->id }})" class="flex w-full items-center gap-2 px-3 py-2 text-start hover:bg-canvas">
                                    <span class="truncate text-sm font-medium text-ink">{{ $match->label() }}</span>
                                    <x-contact-chips :contact="$match" testid="match-chip" :max="2" />
                                    <span class="ms-auto shrink-0 tabular-nums text-xs text-ink-3">{{ $match->phoneLabel() }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <flux:input wire:model="phone" label="Ou um telefone novo" placeholder="(16) 99999-9999" maxlength="32" />
                    <flux:input wire:model="name" label="Nome (opcional)" maxlength="120" />
                </div>
            @endif

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <flux:select wire:model="channelId" label="Canal" placeholder="Escolha o canal">
                        @foreach ($channels as $channel)
                            <flux:select.option :value="$channel->id" :disabled="! $channel->isConnected()">{{ $channel->name }}@unless ($channel->isConnected()) (fora do ar)@endunless</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <div>
                    <flux:select wire:model="sectorId" label="Setor" placeholder="Escolha o setor">
                        @foreach ($sectors as $sector)
                            <flux:select.option :value="$sector->id">{{ $sector->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </div>

            <div>
                <flux:textarea wire:model="text" label="Primeira mensagem" rows="3" placeholder="Escreva a mensagem que abre a conversa" />
            </div>

            @if ($failure)
                <p class="rounded-md bg-danger/10 px-3 py-2 text-sm text-danger" role="alert">{{ $failure }}</p>
            @endif

            {{-- Esc, véu e arrasto não descartam o texto digitado (resources/js/inbox-modal.js): só o Cancelar fecha. --}}
            <p role="status" x-text="warning" class="text-sm text-warn empty:hidden"></p>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button size="sm" variant="filled">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button size="sm" type="submit" variant="primary" icon="paper-airplane">Iniciar conversa</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
