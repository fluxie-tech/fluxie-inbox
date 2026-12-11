@php
    $edge = $inset ? '-mx-6 -mt-6 mb-6 lg:-mx-8 lg:-mt-8' : '';
    $downNames = $down->pluck('name')->join(', ');
@endphp

{{-- Uma linha só (spec 4a): surface com borda de baixo; só o ponto leva a cor do estado. Sem aviso visível, o CSS esconde a linha. --}}
<div class="{{ $edge }} flex flex-wrap items-center gap-y-0.5 border-b border-line bg-surface px-5 py-1 text-xs text-ink" data-alert-line>
    {{-- Estado para o sino e o som (alerts.js): vive aqui porque o Banner está em todo layout e o sino é lazy. --}}
    <i hidden data-alert-state="{{ json_encode($alertState) }}"></i>

    <div role="alert" aria-live="assertive" class="flex min-w-0 flex-wrap items-center">
        @if ($down->isNotEmpty())
            <div class="me-4 flex min-w-0 items-center gap-2 rounded-md bg-danger-soft px-2" data-alert="connection-down" data-dismiss="whatsapp" data-signature="{{ $downSignature }}">
                <flux:icon.exclamation-triangle variant="micro" class="shrink-0 text-danger" aria-hidden="true" />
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

        <div id="alerts-offline" wire:ignore hidden class="me-4 flex items-center gap-2 rounded-md bg-danger-soft px-2" data-dismiss="offline" data-signature="0">
            <flux:icon.exclamation-triangle variant="micro" class="shrink-0 text-danger" aria-hidden="true" />
            <strong class="font-medium">Sem conexão com o servidor</strong>
        </div>
    </div>

    <div role="status" aria-live="polite" class="flex min-w-0 flex-wrap items-center">
        <div id="alerts-reconnecting" wire:ignore hidden class="me-4 flex items-center gap-2 rounded-md bg-warn-soft px-2" data-dismiss="offline" data-signature="0">
            <span class="size-3.5 shrink-0 animate-spin rounded-full border-2 border-warn/30 border-t-warn motion-reduce:animate-none" aria-hidden="true"></span>
            <strong class="font-medium">Reconectando ao servidor…</strong>
        </div>

        @if ($breached > 0)
            <div class="me-4 flex items-center gap-2 rounded-md bg-danger-soft px-2" data-alert="sla-breached" data-dismiss="sla" data-signature="{{ $breached }}">
                <flux:icon.exclamation-triangle variant="micro" class="shrink-0 text-danger" aria-hidden="true" />
                <strong class="font-medium">SLA estourado: {{ $breached }}</strong>
                <a href="{{ route('inbox') }}" wire:navigate class="inline-flex min-h-6 items-center rounded-md px-1 font-medium underline underline-offset-2">Abrir</a>
            </div>
        @endif

        @if ($recovered !== '')
            <div class="me-4 flex min-w-0 items-center gap-2 rounded-md bg-ok-soft px-2" data-alert="connection-up" data-dismiss="recovered" data-signature="{{ $recovered }}" x-data="recoveryBanner">
                <flux:icon.check-circle variant="micro" class="shrink-0 text-ok" aria-hidden="true" />
                <strong class="font-medium">WhatsApp voltou: {{ $recovered }}</strong>
            </div>
        @endif
    </div>

    <flux:button type="button" size="xs" variant="ghost" icon="x-mark" aria-label="Dispensar avisos" class="ms-auto shrink-0" data-dismiss-all />
</div>
