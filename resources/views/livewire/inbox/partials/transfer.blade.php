                <form wire:key="panel-transfer" wire:submit="transfer" x-data="inboxPanel" x-on:keydown.escape.window="escape" class="flex flex-wrap items-end gap-3 border-b border-line bg-surface px-4 py-3">
                    {{-- Setor atual que não recebe tickets (desativado ou nenhum) segue como primeira opção, marcada e válida só junto com uma pessoa. --}}
                    @php
                        $currentOutside = $ticket->sector_id === null || ! $sectors->contains('id', $ticket->sector_id);
                        $chosenSector = $sectors->firstWhere('id', $transferSectorId) ?? ($transferSectorId === $ticket->sector_id ? $ticket->sector : null);
                    @endphp
                    <div class="w-48">
                        <flux:select size="sm" wire:model.live="transferSectorId" label="Transferir para o setor" :placeholder="$currentOutside ? null : 'Escolha o setor'">
                            @if ($currentOutside)
                                <flux:select.option :value="$ticket->sector_id ?? ''">{{ $ticket->sector?->name ?? 'Fila geral' }} (atual)</flux:select.option>
                            @endif
                            @foreach ($sectors as $sector)
                                <flux:select.option :value="$sector->id">{{ $sector->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    @if ($canTransferToPerson)
                        <div class="w-80" x-data="onlineOptions">
                            <flux:select size="sm" wire:model="transferUserId" label="Pessoa (opcional)">
                                <flux:select.option value="">Ninguém: vai para a fila do setor</flux:select.option>
                                @if ($people['members']->isNotEmpty())
                                    <flux:select.group :label="$chosenSector?->name ?? 'Atendentes'">
                                        @foreach ($people['members'] as $person)
                                            <flux:select.option :value="$person->id" data-online-user="{{ $person->id }}">{{ $person->name }} · {{ $person->handling_count }} em atendimento</flux:select.option>
                                        @endforeach
                                    </flux:select.group>
                                @endif
                                @if ($people['supervision']->isNotEmpty())
                                    <flux:select.group label="Supervisão">
                                        @foreach ($people['supervision'] as $person)
                                            <flux:select.option :value="$person->id" data-online-user="{{ $person->id }}">{{ $person->name }} · {{ $person->handling_count }} em atendimento</flux:select.option>
                                        @endforeach
                                    </flux:select.group>
                                @endif
                            </flux:select>
                        </div>
                    @endif
                    <div class="min-w-72 flex-1">
                        <flux:input size="sm" wire:model="transferNote" name="transferNote" label="Nota (opcional, só para a equipe)" maxlength="500" />
                    </div>
                    <flux:button type="submit" variant="primary" size="sm">Transferir</flux:button>
                    <flux:button type="button" size="sm" variant="subtle" x-on:click="close">Cancelar</flux:button>
                </form>
