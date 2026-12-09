<x-settings-page route="configuracoes.canais" title="Canais" subtitle="Conexão do WhatsApp" width="wide">
    <div data-testid="split-grid" class="mt-6 grid gap-5 2xl:grid-cols-2 2xl:items-start">
        <div class="2xl:col-span-2 flex gap-3 rounded-xl border border-warn-line bg-warn-soft px-4 py-3 text-warn" role="note">
            <flux:icon.exclamation-triangle class="mt-0.5 size-4 shrink-0" />
            <div class="text-xs leading-relaxed">
                <p class="text-sm font-semibold">Sem failover entre números</p>
                <p>Se um número cair, o outro não assume a fila. Um alerta vai para supervisor e admin, e a equipe atende pelos dois inboxes.</p>
            </div>
        </div>

        <div class="2xl:col-span-2 grid items-start gap-5 xl:grid-cols-2">
            @foreach ($channels as $channel)
                <livewire:settings.channel-card :channel="$channel" :key="'channel-'.$channel->id" />
            @endforeach
        </div>

        <x-panel title="Adicionar número">
            <div class="p-4">
                <div class="flex items-end gap-2">
                    <div class="flex-1">
                        <flux:input size="sm" wire:model="sessionName" label="Nome da sessão" placeholder="principal" />
                        @error('sessionName')
                            <p class="mt-2 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                    <flux:button size="sm" variant="primary" wire:click="addChannel" wire:loading.attr="disabled">
                        Adicionar
                    </flux:button>
                </div>

                <p class="mt-2 text-xs leading-relaxed text-ink-3">
                    Cada número tem sua sessão no WAHA. Depois de adicionar, use Conectar no cartão do número.
                    Para voltar um número cuja sessão você excluiu, use Conectar no cartão dele: o canal e os tickets continuam lá.
                    Outro nome cria um canal novo, sem o histórico.
                </p>
            </div>
        </x-panel>

        <x-panel title="Ligações">
            <form wire:submit="saveCalls" class="space-y-4 p-4">
                <flux:switch wire:model="rejectCalls" label="Recusar ligações" />

                <div>
                    <flux:textarea wire:model="callMessage" label="Mensagem enviada a quem ligar" rows="3" x-bind:disabled="! $wire.rejectCalls" />
                    @error('callMessage')
                        <p class="mt-2 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <p class="text-xs leading-relaxed text-ink-3">
                    A ligação deixa de tocar também no celular. Salvar uma mudança reinicia a conexão do WhatsApp por alguns segundos.
                </p>

                <div class="flex items-center gap-3">
                    <flux:button type="submit" size="sm" variant="primary" wire:loading.attr="disabled" wire:target="saveCalls">Salvar</flux:button>
                    @if ($callsNotice !== '')
                        <p role="status" class="text-xs text-ink-2">{{ $callsNotice }}</p>
                    @endif
                </div>
            </form>
        </x-panel>

        <x-panel class="2xl:col-span-2" title="Webhook de entrada">
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                <p class="min-w-0 break-all font-mono text-xs text-ink-2">{{ $webhookUrl }}</p>
                <x-status-badge :tone="$receiving ? 'ok' : 'neutral'">{{ $receiving ? 'recebendo' : 'sem eventos recentes' }}</x-status-badge>
            </div>
        </x-panel>

        <x-panel class="2xl:col-span-2" title="Últimos eventos">
            @if ($lastEvents === [])
                <p class="px-4 py-3 text-xs text-ink-3">Nenhum evento recebido ainda.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-canvas text-ink-3">
                            <tr>
                                <th class="px-4 py-2 font-semibold">Evento</th>
                                <th class="px-4 py-2 font-semibold">Sessão</th>
                                <th class="px-4 py-2 font-semibold">Hora</th>
                            </tr>
                        </thead>
                        <tbody class="text-ink-2">
                            @foreach ($lastEvents as $event)
                                <tr class="border-t border-line">
                                    <td class="px-4 py-2 font-mono">{{ $event['event'] }}</td>
                                    <td class="px-4 py-2 font-mono">{{ $event['session'] ?? '—' }}</td>
                                    <td class="px-4 py-2 whitespace-nowrap tabular-nums">{{ $event['at'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-panel>
    </div>
</x-settings-page>
