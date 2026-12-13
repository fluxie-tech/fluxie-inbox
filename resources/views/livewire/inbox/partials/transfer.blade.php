{{-- Modal Transferir (480 px). Sempre no DOM com a conversa aberta, para o Flux achar o diálogo; o conteúdo só existe com o painel aberto (`$panel`), quando o componente entrega `$ticket`, `$sectors`, `$people`, `$canTransferToPerson` e `$transferSectorId`/`$transferUserId` (propriedades públicas). Abrir, fechar e o toast são do Inbox.php; foco preso, Esc e foco de volta ao botão Transferir são do <dialog>; Esc não descarta a nota digitada (resources/js/inbox-modal.js). --}}
<flux:modal name="transfer" wire:key="panel-transfer" class="w-[480px] max-w-[calc(100vw-2rem)] inbox-modal sheet">
    @if ($panel === 'transfer')
        {{-- Setor atual que não recebe tickets (desativado ou nenhum) segue como primeira opção, marcada e válida só junto com uma pessoa. --}}
        @php
            $currentOutside = $ticket->sector_id === null || ! $sectors->contains('id', $ticket->sector_id);
            $chosenSector = $sectors->firstWhere('id', $transferSectorId) ?? ($transferSectorId === $ticket->sector_id ? $ticket->sector : null);
            $card = 'flex min-w-0 cursor-pointer items-center gap-3 rounded-lg border border-line-strong bg-surface px-3 py-2 text-sm text-ink has-checked:border-accent has-checked:bg-accent-soft forced-colors:has-checked:outline-4 forced-colors:has-checked:outline-[Highlight] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent-content';
            // O foco entra no setor marcado (o atual, ou o primeiro quando o atual não recebe e nada está marcado).
            $focusSectorId = $currentOutside ? null : ($transferSectorId ?? $sectors->first()?->id);
        @endphp
        <form wire:submit="transfer" x-data="inboxModal" data-releases-panel class="space-y-5 transition-opacity data-loading:pointer-events-none data-loading:opacity-60">
            <div>
                <flux:heading level="2" size="lg" id="transfer-title">Transferir conversa</flux:heading>
                <flux:subheading>{{ $ticket->contact->label() }} · {{ $ticket->protocol }}</flux:subheading>
            </div>

            <fieldset class="min-w-0">
                <legend class="mb-2 text-sm font-medium text-ink">Setor</legend>
                <div class="grid grid-cols-2 gap-2">
                @if ($currentOutside)
                    <label class="{{ $card }}">
                        <input type="radio" name="transfer-sector" class="size-4 accent-accent" @checked($transferSectorId === $ticket->sector_id) autofocus wire:click="$set('transferSectorId', {{ $ticket->sector_id ?? 'null' }})">
                        <span class="min-w-0 font-medium break-words">{{ $ticket->sector?->name ?? 'Fila geral' }} (atual)</span>
                    </label>
                @endif
                @foreach ($sectors as $sector)
                    <label wire:key="transfer-sector-{{ $sector->id }}" class="{{ $card }}">
                        <input type="radio" name="transfer-sector" class="size-4 accent-accent" @checked($transferSectorId === $sector->id) @if ($sector->id === $focusSectorId) autofocus @endif wire:click="$set('transferSectorId', {{ $sector->id }})">
                        <span class="min-w-0 font-medium break-words">{{ $sector->name }}</span>
                    </label>
                @endforeach
                </div>
                <flux:error name="transferSectorId" />
            </fieldset>

            @if ($canTransferToPerson)
                <fieldset class="min-w-0 space-y-2">
                    <legend class="mb-1 text-sm font-medium text-ink">Para quem</legend>
                    {{-- O morph só troca atributos, não a propriedade `checked` de um rádio já tocado: com o setor na chave, trocar de setor recria os rádios de pessoa e a tela volta a bater com `transferUserId` (nulo). --}}
                    <label wire:key="transfer-any-{{ $transferSectorId }}" class="{{ $card }}">
                        <input type="radio" name="transfer-person" class="size-4 accent-accent" @checked($transferUserId === null) wire:click="$set('transferUserId', null)">
                        <span class="font-medium">Qualquer pessoa do setor</span>
                    </label>
                    @foreach (['members' => $chosenSector?->name ?? 'Atendentes', 'supervision' => 'Supervisão'] as $group => $groupLabel)
                        @if ($people[$group]->isNotEmpty())
                            <div wire:key="transfer-group-{{ $transferSectorId }}-{{ $group }}" role="group" aria-label="{{ $groupLabel }}" class="space-y-2">
                                <p class="pt-1 text-xs font-medium text-ink-3">{{ $groupLabel }}</p>
                                @foreach ($people[$group] as $person)
                                    <label wire:key="transfer-person-{{ $transferSectorId }}-{{ $person->id }}" class="{{ $card }} flex-wrap">
                                        <input type="radio" name="transfer-person" class="size-4 accent-accent" @checked($transferUserId === $person->id) wire:click="$set('transferUserId', {{ $person->id }})">
                                        <span class="min-w-0 flex-1 basis-40">{{ $person->name }} · {{ $person->handling_count }} em atendimento</span>
                                        {{-- Online e Ausente só valem com a pessoa no canal `team`; "Ausente" (sem uso há 10 min) é do servidor e não impede escolher. --}}
                                        <x-status-badge tone="{{ $person->away ? 'warn' : 'ok' }}" x-cloak x-show="$store.teamPresence.online({{ $person->id }})" class="shrink-0">{{ $person->away ? 'Ausente' : 'Online' }}</x-status-badge>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                    <flux:error name="transferUserId" />
                </fieldset>
            @endif

            <flux:textarea wire:model="transferNote" name="transferNote" rows="2" resize="vertical" label="Nota para quem recebe (opcional)" placeholder="Só a equipe vê esta nota" maxlength="500" />

            <p role="status" x-text="warning" class="text-sm text-warn empty:hidden"></p>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button" size="sm" variant="subtle">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" size="sm" variant="primary">Transferir</flux:button>
            </div>
        </form>
        {{-- Irmão do formulário, que não tem `aria-busy`: ele guarda regiões vivas (o aviso de rascunho) e o leitor de tela poderia segurar os avisos. --}}
        <p role="status" class="sr-only"><span wire:loading wire:target="transfer">Transferindo…</span></p>
    @endif
</flux:modal>
