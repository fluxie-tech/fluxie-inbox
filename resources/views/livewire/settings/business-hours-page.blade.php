<x-settings-page route="configuracoes.horario" title="Horário e SLA" subtitle="Faixas por dia, resposta fora do horário e prazo de primeira resposta">
    @php
        // Em `@php` o `{{` fica literal; num atributo de componente o Blade o tomaria por eco.
        $afterHoursSubtitle = 'Enviada uma vez a cada período fechado, quando o cliente escreve fora do horário, também em conversa já em atendimento. Não é enviada se alguém da equipe respondeu nos últimos 5 minutos ou se a automação já avisou. Variáveis: {{horario}} e {{proximo_horario}}.';
    @endphp

    <div class="mt-6 grid gap-5">
        <x-panel title="Faixas de atendimento" subtitle="Ligue o interruptor dos dias de atendimento; várias faixas no mesmo dia permitem pausa de almoço. Dia desligado fica fechado. Sem nenhum dia aberto, o atendimento conta como sempre aberto.">
            <form wire:submit="saveHours">
                @foreach (\App\Livewire\Settings\BusinessHoursPage::WEEKDAYS as $weekday => $label)
                    @php($isOpen = $this->isDayOpen($weekday))
                    <div class="flex flex-wrap items-start gap-x-4 gap-y-2 border-t border-line px-4 py-3 first:border-t-0" wire:key="day-{{ $weekday }}">
                        <label data-switch-row class="flex min-h-8 w-60 shrink-0 cursor-pointer items-center gap-3 pointer-coarse:min-h-11">
                            <flux:switch :checked="$isOpen" wire:change="setDayOpen({{ $weekday }}, $event.target.checked)" aria-label="{{ $label }}: aberto" />
                            <span data-day-name class="text-sm font-medium text-ink">{{ $label }}</span>
                            <span class="text-xs text-ink-2">{{ $isOpen ? 'Aberto' : 'Fechado' }}</span>
                        </label>

                        <div data-day-windows class="order-last w-full min-w-0 space-y-2 sm:order-none sm:w-auto sm:flex-1">
                            @forelse ($isOpen ? ($days[$weekday] ?? []) : [] as $index => $window)
                                <div class="flex items-center gap-2" wire:key="day-{{ $weekday }}-{{ $index }}">
                                    <flux:input size="sm" type="time" wire:model="days.{{ $weekday }}.{{ $index }}.opens" aria-label="{{ $label }}: abre às" />
                                    <span class="text-xs text-ink-3">até</span>
                                    <flux:input size="sm" type="time" wire:model="days.{{ $weekday }}.{{ $index }}.closes" aria-label="{{ $label }}: fecha às" />
                                    <flux:button type="button" size="xs" variant="subtle" icon="x-mark" class="shrink-0" wire:click="removeWindow({{ $weekday }}, {{ $index }})" aria-label="Remover faixa" title="Remover faixa" />
                                </div>
                            @empty
                                <p class="pt-1.5 text-xs text-ink-3">Fechado</p>
                            @endforelse

                            @error('days.'.$weekday)
                                <p class="text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        @if ($isOpen)
                            <flux:button class="ms-auto pointer-coarse:mt-2.5" type="button" size="xs" variant="subtle" icon="plus" wire:click="addWindow({{ $weekday }})">Faixa</flux:button>
                        @endif
                    </div>
                @endforeach

                <div data-panel-footer class="flex items-center gap-3 border-t border-line px-4 py-3">
                    <flux:button type="submit" variant="primary" size="sm">Salvar horário</flux:button>
                    @if (session('saved'))
                        <p class="text-xs text-ok" role="status">{{ session('saved') }}</p>
                    @endif
                </div>
            </form>
        </x-panel>

        <x-panel title="Prazo de primeira resposta (SLA)" subtitle="Minutos de funcionamento até a primeira resposta humana. Aparece nos relatórios e nos alertas de espera.">
            <form wire:submit="saveSla">
                <div class="flex flex-wrap items-start gap-4 p-4">
                    <div class="w-40">
                        <flux:input type="number" min="1" max="1440" label="Minutos" wire:model.live.debounce.400ms="slaMinutes" />
                    </div>
                    <div class="w-52">
                        <flux:input type="number" min="1" max="100" label="Meta de SLA cumprido (%)" wire:model="slaTargetPercent" />
                        <p class="mt-1 text-xs text-ink-3">De 1 a 100%.</p>
                    </div>
                </div>

                <p class="px-4 pb-4 text-sm text-ink-2" aria-live="polite">
                    @if ($slaPreview)
                        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-warn" aria-hidden="true"></span>Âmbar a partir de {{ $slaPreview['warn'] }}</span>,
                        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-danger" aria-hidden="true"></span>vermelho depois de {{ $slaPreview['due'] }}</span>.
                    @endif
                </p>

                <div data-panel-footer class="flex items-center gap-3 border-t border-line px-4 py-3">
                    <flux:button type="submit" variant="primary" size="sm">Salvar prazo</flux:button>
                    @if (session('saved-sla'))
                        <p class="text-xs text-ok" role="status">{{ session('saved-sla') }}</p>
                    @endif
                </div>
            </form>
        </x-panel>

        <x-panel title="Resposta automática fora do horário" :subtitle="$afterHoursSubtitle">
            <form wire:submit="saveMessage">
                <div data-switch-row class="border-b border-line px-4 py-3">
                    <flux:switch wire:model="afterHoursEnabled" label="Responder fora do horário" />
                </div>

                <div class="p-4">
                    <flux:textarea wire:model="afterHoursMessage" rows="4" label="Texto (em branco usa o padrão)" />

                    <p class="mt-3 text-xs text-ink-3">Prévia agora</p>
                    <p class="mt-1 rounded-md bg-accent-soft px-3 py-2 text-sm whitespace-pre-wrap text-ink">{{ $preview }}</p>
                </div>

                <div data-panel-footer class="flex items-center gap-3 border-t border-line px-4 py-3">
                    <flux:button type="submit" variant="primary" size="sm">Salvar resposta</flux:button>
                    @if (session('saved-message'))
                        <p class="text-xs text-ok" role="status">{{ session('saved-message') }}</p>
                    @endif
                </div>
            </form>
        </x-panel>
    </div>
</x-settings-page>
