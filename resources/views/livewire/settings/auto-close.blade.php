@use('App\Settings\AutoCloseSettings')
<x-settings-page route="configuracoes.encerramento-automatico" title="Encerramento automático" subtitle="Encerra o chamado parado quando a última mensagem foi nossa. Chamado na fila e cliente esperando resposta nunca encerram sozinhos.">
<div class="mt-6">
<x-panel>
    <form wire:submit="save">
        <div data-switch-row class="border-b border-line px-4 py-3">
            <flux:switch wire:model="enabled" label="Encerrar chamados parados" />
        </div>

        <div class="space-y-5 p-4">
            <div>
                <p class="text-sm font-medium text-ink">Tempo parado até avisar (ou encerrar, sem aviso)</p>
                <div class="mt-2 flex max-w-xs gap-2">
                    <flux:input type="number" min="0" wire:model="idleHours" label="Horas" />
                    <flux:input type="number" min="0" wire:model="idleMinutes" label="Minutos" />
                </div>
            </div>

            <flux:switch wire:model="businessHoursOnly" label="Contar só o horário de atendimento" description="Conta só o tempo dentro do horário de atendimento; o aviso e a despedida também só saem nesse horário." />

            <div class="space-y-3 border-t border-line pt-4">
                <flux:switch wire:model="warnEnabled" label="Avisar antes de encerrar" />
                <flux:textarea wire:model.live.debounce.400ms="warnMessage" rows="3" label="Texto do aviso" />
                <p class="text-end text-xs tabular-nums {{ mb_strlen($warnMessage) > AutoCloseSettings::MAX_MESSAGE ? 'text-danger' : 'text-ink-3' }}">{{ mb_strlen($warnMessage) }} / {{ AutoCloseSettings::MAX_MESSAGE }}</p>
                <p class="text-xs text-ink-3">Use @{{nome}} e @{{protocolo}} no texto.</p>
                <p class="text-xs text-ink-3">Prévia</p>
                <x-bubble-preview :text="$warnPreview" />

                <p class="text-sm font-medium text-ink">Espera entre o aviso e o encerramento</p>
                <div wire:key="auto-close-after-warn" class="flex max-w-xs gap-2">
                    <flux:input type="number" min="0" wire:model="afterWarnHours" label="Horas" />
                    <flux:input type="number" min="0" wire:model="afterWarnMinutes" label="Minutos" />
                </div>
            </div>

            <div class="space-y-3 border-t border-line pt-4">
                <flux:switch wire:model="farewellEnabled" label="Enviar despedida ao encerrar" />
                <flux:textarea wire:model.live.debounce.400ms="farewellMessage" rows="3" label="Texto da despedida" />
                <p class="text-end text-xs tabular-nums {{ mb_strlen($farewellMessage) > AutoCloseSettings::MAX_MESSAGE ? 'text-danger' : 'text-ink-3' }}">{{ mb_strlen($farewellMessage) }} / {{ AutoCloseSettings::MAX_MESSAGE }}</p>
                <p class="text-xs text-ink-3">Use @{{nome}} e @{{protocolo}} no texto.</p>
                <p class="text-xs text-ink-3">Prévia</p>
                <x-bubble-preview :text="$farewellPreview" />
            </div>
        </div>

        <div data-panel-footer class="flex items-center gap-3 border-t border-line px-4 py-3">
            <flux:button type="submit" variant="primary" size="sm">Salvar</flux:button>
            @if (session('saved-auto-close'))
                <p class="text-xs text-ok" role="status">{{ session('saved-auto-close') }}</p>
            @endif
        </div>
    </form>
</x-panel>
</div>
</x-settings-page>
