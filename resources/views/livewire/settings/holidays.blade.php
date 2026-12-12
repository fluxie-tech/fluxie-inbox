<x-settings-page route="configuracoes.feriados" title="Feriados" subtitle="Nas datas em que a empresa fecha, o atendimento fica fechado o dia todo.">
<div class="mt-6">
<x-panel>
    <form wire:submit="addHoliday" class="flex flex-wrap items-start gap-2 border-b border-line p-4">
        <flux:input size="sm" type="date" wire:model.live.blur="holidayDate" label="Data" />
        <div class="min-w-40 flex-1">
            <flux:input size="sm" wire:model.live.blur="holidayName" label="Nome" maxlength="120" />
        </div>
        <div>
            <flux:select size="sm" wire:model="holidayKind" label="Tipo">
                @foreach (\App\Enums\HolidayKind::cases() as $kind)
                    <flux:select.option value="{{ $kind->value }}">{{ $kind->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <flux:button type="submit" size="sm" class="mt-6.5">Adicionar</flux:button>
    </form>

    @forelse ($holidaysByYear as $year => $holidays)
        <section aria-labelledby="holidays-{{ $year }}" wire:key="holidays-year-{{ $year }}">
            <h3 id="holidays-{{ $year }}" class="border-b border-line bg-muted px-4 py-2 text-xs font-medium text-ink-2">{{ $year }}</h3>
            <ul class="text-sm">
        @foreach ($holidays as $holiday)
            <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-line px-4 py-3 last:border-b-0" wire:key="holiday-{{ $holiday->id }}">
                <span class="min-w-0 flex-1">
                    <span class="tabular-nums text-xs text-ink-3">{{ $holiday->date->format('d/m/Y') }} {{-- Data de calendário, sem fuso: o dia da semana vem direto dela. --}}{{ \App\Livewire\Settings\Holidays::WEEKDAYS[$holiday->date->dayOfWeek] }}</span> · {{ $holiday->name }}
                    <span class="mt-1 block"><x-status-badge :status="$holiday->kind" /></span>
                </span>
                <flux:select size="sm" class="w-36" wire:change="setKind({{ $holiday->id }}, $event.target.value)" aria-label="Tipo do feriado {{ $holiday->name }} em {{ $holiday->date->format('d/m/Y') }}">
                    @foreach (\App\Enums\HolidayKind::cases() as $kind)
                        <flux:select.option value="{{ $kind->value }}" :selected="$holiday->kind === $kind">{{ $kind->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:switch :checked="$holiday->closes" wire:change="setCloses({{ $holiday->id }}, {{ $holiday->closes ? 'false' : 'true' }})" label="A empresa fecha" aria-label="A empresa fecha em {{ $holiday->name }} ({{ $holiday->date->format('d/m/Y') }})" />
                <flux:button type="button" size="xs" variant="subtle" icon="trash" class="hover:text-danger! focus-visible:text-danger!" wire:click="removeHoliday({{ $holiday->id }})" data-confirm="Remover este feriado?" data-confirm-label="Remover" data-confirm-tone="danger" aria-label="Remover feriado" />
            </li>
        @endforeach
            </ul>
        </section>
    @empty
        <p class="px-4 py-3 text-xs text-ink-3">Nenhum feriado cadastrado.</p>
    @endforelse

    <div class="space-y-4 border-t border-line p-4">
        <h3 class="text-sm font-medium text-ink">Importar feriados</h3>

        <div class="space-y-2">
            <p class="text-xs text-ink-3">1. Informe a cidade e o período para gerar o pedido para a IA.</p>
            <div class="flex flex-wrap items-end gap-2">
                <div class="min-w-40 flex-1">
                    <flux:input wire:model.live.debounce.400ms="promptCity" label="Cidade" maxlength="80" />
                </div>
                <div class="w-20">
                    <flux:input wire:model.live.debounce.400ms="promptUf" label="UF" maxlength="2" />
                </div>
                <flux:input type="date" wire:model.live="promptFrom" label="De" />
                <flux:input type="date" wire:model.live="promptTo" label="Até" />
            </div>
            @if ($prompt !== null)
                <div x-data="copyKey" class="space-y-2">
                    <flux:textarea x-ref="prompt" readonly rows="7" aria-label="Pedido para a IA">{{ $prompt }}</flux:textarea>
                    <flux:button type="button" size="sm" icon="document-duplicate" @click="copy($refs.prompt.value)">
                        <span x-text="copied ? 'Copiado' : 'Copiar'">Copiar</span>
                    </flux:button>
                </div>
            @endif
        </div>

        <div class="space-y-2">
            <p class="text-xs text-ink-3">2. Cole o prompt em qualquer IA gratuita, salve a resposta como arquivo .json e envie aqui.</p>
            <x-file-picker accept=".json,application/json" wire:model="importFile" aria-label="Arquivo de feriados" />
            @error('importFile')
                <p class="text-xs text-danger">{{ $message }}</p>
            @enderror
            @if ($importError)
                <p class="text-xs text-danger">{{ $importError }}</p>
            @endif
            @if ($imported !== null)
                <p class="text-xs text-ok">{{ $imported === 0 ? 'Nenhum feriado novo para importar.' : $imported.($imported === 1 ? ' feriado importado.' : ' feriados importados.') }}</p>
            @endif
        </div>

        @if ($preview !== [])
            @php($new = $counts['new'] ?? 0)
            <div class="space-y-2">
                <p class="text-xs text-ink-3">3. Confira antes de importar.</p>
                <p class="text-sm text-ink">{{ $new }} novos, {{ $counts['exists'] ?? 0 }} já cadastrados, {{ $counts['error'] ?? 0 }} com erro</p>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="text-xs text-ink-3">
                            <tr>
                                <th class="py-1 pr-3 font-medium">Data</th>
                                <th class="py-1 pr-3 font-medium">Nome</th>
                                <th class="py-1 pr-3 font-medium">Tipo</th>
                                <th class="py-1 font-medium">Situação</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview as $line)
                                <tr class="border-t border-line" wire:key="preview-{{ $loop->index }}">
                                    <td class="whitespace-nowrap py-1.5 pr-3 tabular-nums text-xs text-ink-3">{{ $line['date'] }} {{ $line['weekday'] }}</td>
                                    <td class="py-1.5 pr-3">{{ $line['name'] }}</td>
                                    <td class="py-1.5 pr-3">
                                        @if ($line['kind'] !== '')
                                            <x-status-badge :status="\App\Enums\HolidayKind::from($line['kind'])" />
                                        @endif
                                    </td>
                                    <td class="py-1.5 text-xs {{ $line['state'] === 'error' ? 'text-danger' : 'text-ink-2' }}">{{ $line['status'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex gap-2">
                    @if ($new > 0)
                        <flux:button type="button" size="sm" variant="primary" wire:click="import">Importar {{ $new }} {{ $new === 1 ? 'feriado' : 'feriados' }}</flux:button>
                    @endif
                    <flux:button type="button" size="sm" variant="ghost" wire:click="cancelImport">Cancelar</flux:button>
                </div>
            </div>
        @endif
    </div>
</x-panel>
</div>
</x-settings-page>
