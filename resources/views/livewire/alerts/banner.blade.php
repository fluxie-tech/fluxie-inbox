@php
    $edge = $inset ? '-mx-6 -mt-6 mb-6 lg:-mx-8 lg:-mt-8' : '';
    $downNames = $down->pluck('name')->join(', ');
@endphp

{{-- Uma linha só (spec 4a): surface com borda de baixo; só o ponto leva a cor do estado. Sem aviso visível, o CSS esconde a linha. --}}
<div class="{{ $edge }} flex flex-wrap items-center gap-y-0.5 border-b border-line bg-surface px-5 py-1 text-xs text-ink" data-alert-line>
    <div role="alert" aria-live="assertive" class="flex min-w-0 flex-wrap items-center">
        @if ($down->isNotEmpty())
            <div class="me-4 flex min-w-0 items-center gap-2" data-alert="connection-down" data-dismiss="whatsapp" data-signature="{{ $downSignature }}">
                <span class="size-2 shrink-0 rounded-full bg-danger" aria-hidden="true"></span>
                <strong class="flex min-w-0 gap-1 font-medium"><span class="shrink-0">WhatsApp desconectado:</span> <span class="truncate" title="{{ $downNames }}">{{ $downNames }}</span></strong>
                <flux:dropdown position="bottom" align="start">
                    <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações do aviso de WhatsApp" />
                    <flux:menu>
                        <flux:menu.item wire:click="mute(15)">Silenciar som 15 min</flux:menu.item>
                        <flux:menu.item wire:click="mute(60)">Silenciar 1 h</flux:menu.item>
                        @if ($canSeeChannels)
                            <flux:menu.item :href="route('configuracoes.canais')" wire:navigate>Ver canais</flux:menu.item>
                        @endif
                    </flux:menu>
                </flux:dropdown>
            </div>
        @endif

        <div id="alerts-offline" wire:ignore hidden class="me-4 flex items-center gap-2" data-dismiss="offline" data-signature="0">
            <span class="size-2 shrink-0 rounded-full bg-danger" aria-hidden="true"></span>
            <strong class="font-medium">Sem conexão com o servidor</strong>
        </div>
    </div>

    <div role="status" aria-live="polite" class="flex min-w-0 flex-wrap items-center">
        <div id="alerts-reconnecting" wire:ignore hidden class="me-4 flex items-center gap-2" data-dismiss="offline" data-signature="0">
            <span class="size-2 shrink-0 rounded-full bg-warn" aria-hidden="true"></span>
            <strong class="font-medium">Reconectando ao servidor…</strong>
        </div>

        @if ($breached > 0)
            <div class="me-4 flex items-center gap-2" data-alert="sla-breached" data-dismiss="sla" data-signature="{{ $breached }}">
                <span class="size-2 shrink-0 rounded-full bg-danger" aria-hidden="true"></span>
                <strong class="font-medium">SLA estourado: {{ $breached }}</strong>
                <a href="{{ route('inbox') }}" wire:navigate class="inline-flex min-h-6 items-center rounded-md px-1 font-medium underline underline-offset-2">Abrir</a>
            </div>
        @endif

        @if ($recovered !== '')
            <div class="me-4 flex min-w-0 items-center gap-2" data-alert="connection-up" data-dismiss="recovered" data-signature="{{ $recovered }}" x-data="recoveryBanner">
                <span class="size-2 shrink-0 rounded-full bg-ok" aria-hidden="true"></span>
                <strong class="font-medium">WhatsApp voltou: {{ $recovered }}</strong>
            </div>
        @endif
    </div>

    <flux:button type="button" size="xs" variant="ghost" icon="x-mark" aria-label="Dispensar avisos" class="ms-auto shrink-0" data-dismiss-all />
</div>
