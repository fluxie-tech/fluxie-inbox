@php
    $status = $channel->status;
    $inactive = ! $channel->active;
    // O tom vem do enum (`tone()`); desativado é neutro e sessão removida é erro.
    $tone = $inactive ? 'neutral' : ($sessionMissing ? 'danger' : $status->tone());
    $label = $inactive ? 'Desativado' : ($sessionMissing ? 'Sessão removida' : $status->label());
    $hint = match (true) {
        $inactive => 'Desligado de propósito: aparelho desvinculado, sem alertas e sem resposta nos tickets deste número. Reative e leia o QR para voltar.',
        $sessionMissing => 'A sessão não existe mais no WAHA. Conecte para criá-la de novo e reaproveitar os tickets.',
        $status === \App\Enums\ChannelStatus::WORKING => 'Sessão ativa. Para trocar o aparelho, gere um novo QR.',
        $status === \App\Enums\ChannelStatus::SCAN_QR_CODE => 'Escaneie com o WhatsApp deste número para conectar.',
        default => 'Use Conectar para iniciar a sessão deste número.',
    };
    $primary = $status === \App\Enums\ChannelStatus::WORKING ? 'Reconectar' : ($status === \App\Enums\ChannelStatus::SCAN_QR_CODE ? 'Gerar novo QR' : 'Conectar');
    $confirmAction = ['disconnect' => 'disconnect', 'deactivate' => 'deactivate', 'delete-session' => 'deleteSession', 'delete-channel' => 'deleteChannel'][$confirming ?? ''] ?? null;
    $confirmLabel = ['disconnect' => 'Desconectar', 'deactivate' => 'Desativar', 'delete-session' => 'Excluir sessão', 'delete-channel' => 'Apagar canal'][$confirming ?? ''] ?? '';
@endphp

{{-- `@container`: o QR (224 px) só fica ao lado das informações quando o cartão tem largura para os dois (em 1280 há dois cartões de ~310 px). --}}
<x-panel class="@container" :title="$channel->name" :subtitle="$channel->phoneLabel() ?? 'número ainda não lido'">
    <x-slot:actions>
        <x-status-badge :tone="$tone">{{ $label }}</x-status-badge>
    </x-slot:actions>

    {{-- Conectado, o estado chega pelo evento `channel.status` e pela reconsulta agendada (`app:refresh-channel-status`); o poll de 5 s fica só para o QR e a conexão. --}}
    @if ($status !== \App\Enums\ChannelStatus::WORKING)
        <div data-channel-poll wire:key="channel-poll-{{ $channel->id }}" wire:poll.5s="refreshStatus" hidden></div>
    @endif

    @if ($channel->previous_phone && $channel->phone_changed_at?->gt(now()->subDays(7)))
        <p wire:key="channel-card-phone-changed" class="border-b border-line px-4 py-3 text-xs text-warn" role="status">
            Número alterado de {{ \App\Support\PhoneFormat::display($channel->previous_phone) }} para {{ $channel->phoneLabel() }} em {{ $channel->phone_changed_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}.
        </p>
    @endif

    <div wire:key="channel-card-qr" class="flex flex-col gap-4 p-4 @sm:flex-row">
        @if (! $inactive && $status === \App\Enums\ChannelStatus::SCAN_QR_CODE && $qrValue)
            {{-- Desenhado no navegador com a logo; o `wire:ignore` impede o poll de apagar o canvas. A chave nova a cada QR redesenha. --}}
            <div wire:key="qr-{{ md5($qrValue) }}" data-testid="channel-qr" x-data="channelQr($wire, @js($qrValue), @js(\App\Settings\CompanySettings::logoUrl()))" class="shrink-0">
                <div wire:ignore x-ref="canvas" class="size-56 rounded-[10px] border border-line bg-white p-2 [&>canvas]:size-full" role="img" aria-label="QR do WhatsApp"></div>
            </div>
        @elseif (! $inactive && $status === \App\Enums\ChannelStatus::SCAN_QR_CODE && $qr)
            <img src="{{ $qr }}" alt="QR do WhatsApp" class="size-56 shrink-0 rounded-[10px] border border-line bg-white p-2">
        @else
            <div class="grid size-24 shrink-0 place-items-center rounded-[10px] border border-line bg-canvas text-ink-3" aria-hidden="true">
                <flux:icon.qr-code class="size-8" />
            </div>
        @endif

        <div class="min-w-0 flex-1">
            <p class="text-xs leading-relaxed text-ink-2">{{ $hint }}</p>

            <dl class="mt-3 space-y-1 text-xs">
                <div class="flex justify-between gap-3"><dt class="text-ink-3">Engine</dt><dd class="font-mono text-ink-2">{{ config('services.waha.engine', 'GOWS') }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-3">Sessão</dt><dd class="truncate font-mono text-ink-2">{{ $channel->waha_session }}</dd></div>
                <div class="flex justify-between gap-3">
                    <dt class="text-ink-3">Último evento</dt>
                    <dd class="tabular-nums text-ink-2">{{ $channel->last_event_at?->timezone(config('app.display_timezone'))->format('d/m/Y H:i:s') ?? '—' }}</dd>
                </div>
            </dl>
        </div>
    </div>

    @if (! $inactive && $status === \App\Enums\ChannelStatus::SCAN_QR_CODE && ! $qrValue && ! $qr)
        <p wire:key="channel-card-qr-note" class="border-t border-line px-4 py-3 text-xs text-ink-3">Aguardando o QR do WAHA…</p>
    @elseif (! $inactive && $status === \App\Enums\ChannelStatus::SCAN_QR_CODE)
        <p wire:key="channel-card-qr-note" class="border-t border-line px-4 py-3 text-xs text-ink-3">O QR é renovado automaticamente.</p>
    @endif

    @if (! $inactive)
        <div wire:key="channel-card-backfill" class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-line px-4 py-3">
            <flux:checkbox wire:model="backfill" label="Importar histórico" />
            <div data-testid="backfill-days" class="flex items-center gap-2">
                <flux:input wire:model="backfillDays" type="number" min="1" max="30" class="max-w-24" aria-label="Quantos dias importar" :disabled="! $backfill" />
                <span class="text-xs text-ink-3">dias</span>
            </div>
            <p class="basis-full text-xs leading-relaxed text-ink-3">Desmarcado por padrão. A importação roda depois da conexão e não bloqueia o atendimento. Com o canal conectado, o botão logo abaixo repete a importação.</p>
            @if ($importNotice)
                <p class="basis-full text-xs text-ink-2" role="status">{{ $importNotice }}</p>
            @endif
            @error('backfillDays')
                <p class="basis-full text-xs text-danger">{{ $message }}</p>
            @enderror
        </div>
    @endif

    @if (! $inactive && $status === \App\Enums\ChannelStatus::WORKING)
        <div wire:key="channel-card-import" class="space-y-3 border-t border-line px-4 py-3">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <flux:select size="sm" wire:model="importDays" class="max-w-44" aria-label="Dias a importar">
                    <flux:select.option value="1">Último dia</flux:select.option>
                    <flux:select.option value="5">Últimos 5 dias</flux:select.option>
                    <flux:select.option value="15">Últimos 15 dias</flux:select.option>
                    <flux:select.option value="30">Últimos 30 dias</flux:select.option>
                </flux:select>
                <flux:button size="sm" variant="filled" wire:click="importNow" data-confirm="Importar o histórico agora? Conversas que já existem no sistema são ignoradas; as demais entram como histórico encerrado." data-confirm-label="Importar" data-confirm-tone="primary" wire:loading.attr="disabled">Importar agora</flux:button>
                @error('importDays')
                    <p class="basis-full text-xs text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <flux:select size="sm" wire:model="recoverHours" class="max-w-44" aria-label="Janela da recuperação">
                    <flux:select.option value="1">Última hora</flux:select.option>
                    <flux:select.option value="6">Últimas 6 horas</flux:select.option>
                    <flux:select.option value="24">Últimas 24 horas</flux:select.option>
                    <flux:select.option value="72">Últimas 72 horas</flux:select.option>
                </flux:select>
                <p class="basis-full text-xs leading-relaxed text-ink-3">Busca no WhatsApp o que não chegou ao sistema nesse período. Repetir não duplica nada. A recuperação roda sozinha depois de uma queda e todo dia de madrugada. Para buscar, use Recuperar mensagens no menu Mais ações (⋯).</p>
                @error('recoverHours')
                    <p class="basis-full text-xs text-danger">{{ $message }}</p>
                @enderror
                @if ($recoverNotice)
                    <p class="basis-full text-xs text-ink-2" role="status" @if ($recoverPending) wire:poll.3s="checkRecoverResult" @endif>{{ $recoverNotice }}</p>
                @endif
            </div>
        </div>
    @endif

    <div wire:key="channel-card-actions" x-data="channelActions" class="border-t border-line px-4 py-3">
        <div class="flex flex-wrap items-center gap-2">
            @if ($inactive)
                <flux:button size="sm" variant="primary" wire:click="reactivate" wire:loading.attr="disabled">Reativar</flux:button>
            @else
                <flux:button size="sm" variant="primary" wire:click="connect" wire:loading.attr="disabled">{{ $primary }}</flux:button>
            @endif
            <flux:dropdown align="end">
                <flux:button size="sm" variant="filled" icon="ellipsis-horizontal" aria-label="Mais ações do canal" data-channel-more class="min-w-6" />
                <flux:menu>
                    @if (! $inactive)
                        @if ($status === \App\Enums\ChannelStatus::WORKING)
                            <flux:menu.item wire:click="recover" wire:loading.attr="disabled">Recuperar mensagens</flux:menu.item>
                        @endif
                        <flux:menu.item variant="danger" class="text-danger! dark:text-red-200!" data-testid="acao-destrutiva" wire:click="ask('disconnect')">Desconectar</flux:menu.item>
                        <flux:menu.item variant="danger" class="text-danger! dark:text-red-200!" data-testid="acao-destrutiva" wire:click="ask('deactivate')">Desativar</flux:menu.item>
                    @endif
                    <flux:menu.item variant="danger" class="text-danger! dark:text-red-200!" data-testid="acao-destrutiva" wire:click="ask('delete-session')">Excluir sessão</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
            @unless ($hasHistory)
                <flux:button size="sm" variant="ghost" wire:click="ask('delete-channel')">Apagar canal</flux:button>
            @endunless
        </div>

        @if ($confirmAction)
            <div class="mt-3 rounded-[10px] border border-warn-line bg-warn-soft px-3 py-2 text-xs text-warn" role="alert">
                @if ($confirming === 'delete-channel')
                    Apagar este canal de vez? Ele nunca atendeu ninguém, então nada é perdido. A sessão também sai do WAHA.
                @elseif ($openTickets > 0)
                    Este canal tem {{ $openTickets }} {{ $openTickets === 1 ? 'ticket aberto' : 'tickets abertos' }}. Eles continuam no painel, mas não dá para responder até o canal voltar.
                @else
                    Este canal não tem tickets abertos. Os tickets e as mensagens continuam guardados.
                @endif
                @if ($confirming === 'disconnect')
                    O WhatsApp para de receber e enviar mensagens até você conectar de novo.
                @endif
                @if ($confirming === 'deactivate')
                    O aparelho será desvinculado: para reativar é preciso escanear o QR de novo.
                @endif
                @if ($confirming === 'delete-session' && $channel->active)
                    Um canal ativo sem sessão conta como queda e dispara o alerta de canal desconectado. Para parar sem alerta, use Desativar.
                @endif
                <div class="mt-2 flex gap-2">
                    <flux:button size="sm" variant="primary" wire:click="{{ $confirmAction }}" wire:loading.attr="disabled">Confirmar {{ $confirmLabel }}</flux:button>
                    <flux:button size="sm" variant="filled" wire:click="cancel" x-on:click="focusMore">Cancelar</flux:button>
                </div>
            </div>
        @endif

        @if ($errorMessage)
            <p class="mt-3 rounded-[10px] border border-danger/30 bg-danger/5 px-3 py-2 text-xs text-danger">
                {{ $errorMessage }}
            </p>
        @endif
    </div>

    <details wire:ignore.self wire:key="channel-card-more" class="group border-t border-line">
        <summary class="cursor-pointer px-4 py-3 text-xs font-semibold text-ink-2 hover:text-ink">Mais opções</summary>

        <div class="space-y-5 px-4 pb-4">
            <div wire:key="channel-card-rename" class="flex items-end gap-2">
                <div class="flex-1">
                    <flux:input size="sm" wire:model="channelName" label="Nome do canal" />
                    @error('channelName')
                        <p class="mt-2 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <flux:button wire:click="rename" size="sm">Salvar nome</flux:button>
            </div>

            @if (! $inactive && $status === \App\Enums\ChannelStatus::SCAN_QR_CODE)
                <div wire:key="channel-card-pairing">
                    <p class="text-sm font-semibold text-ink">Conectar com código de pareamento</p>

                    <div class="mt-3 flex gap-2">
                        <button
                            type="button"
                            wire:click="$set('authMethod', 'qr')"
                            class="rounded-[10px] px-3 py-1.5 text-sm font-semibold {{ $authMethod === 'qr' ? 'bg-accent text-accent-foreground' : 'border border-line text-ink-2' }}"
                        >
                            QR
                        </button>
                        <button
                            type="button"
                            wire:click="$set('authMethod', 'code')"
                            class="rounded-[10px] px-3 py-1.5 text-sm font-semibold {{ $authMethod === 'code' ? 'bg-accent text-accent-foreground' : 'border border-line text-ink-2' }}"
                        >
                            Código de pareamento
                        </button>
                    </div>

                    @if ($authMethod === 'code')
                        <div class="mt-4 space-y-3">
                            <flux:input
                                wire:model="pairingPhone"
                                label="Telefone do WhatsApp"
                                placeholder="+55 (16) 99812-4477"
                            />
                            @error('pairingPhone')
                                <p class="text-xs text-danger">{{ $message }}</p>
                            @enderror

                            <flux:button wire:key="channel-card-pairing-send" size="sm" variant="filled" wire:click="requestPairingCode" wire:loading.attr="disabled">
                                Gerar código
                            </flux:button>

                            @if ($pairingCode)
                                <div class="rounded-[10px] bg-canvas px-4 py-3">
                                    <p class="font-mono text-2xl tracking-widest text-ink">{{ $pairingCode }}</p>
                                    <p class="mt-1 text-xs text-ink-3">
                                        WhatsApp → Aparelhos conectados → Conectar aparelho → Conectar com número de telefone.
                                    </p>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            @if (! $inactive && $status === \App\Enums\ChannelStatus::WORKING)
                <div wire:key="channel-card-test">
                    <p class="text-sm font-semibold text-ink">Enviar texto de teste</p>

                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <flux:input wire:model="testPhone" label="Telefone" placeholder="+55 (16) 99812-4477" />
                        <flux:input wire:model="testText" label="Mensagem" />
                    </div>

                    @error('testPhone')
                        <p class="mt-2 text-xs text-danger">{{ $message }}</p>
                    @enderror
                    @error('testText')
                        <p class="mt-2 text-xs text-danger">{{ $message }}</p>
                    @enderror

                    <div wire:key="channel-card-test-send" class="mt-3">
                        <flux:button size="sm" variant="filled" wire:click="sendTest" wire:loading.attr="disabled">
                            Enviar teste
                        </flux:button>
                    </div>

                    @if ($sentMessage)
                        <p class="mt-3 text-xs text-ok">{{ $sentMessage }}</p>
                    @endif
                </div>
            @endif
        </div>
    </details>
</x-panel>
