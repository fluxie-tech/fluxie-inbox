@php
    $status = $channel->status;
    $inactive = ! $channel->active;
    $tone = $inactive ? 'neutral' : ($sessionMissing ? 'danger' : $status->tone());
    // Recém-criado, o WAHA ainda não iniciou a sessão (STOPPED): aqui o "Parado" soaria a defeito.
    $label = $inactive ? 'Desativado' : ($sessionMissing ? 'Sessão removida' : ($status === \App\Enums\ChannelStatus::STOPPED ? 'Aguardando conexão' : $status->label()));
@endphp

{{-- QR do assistente de primeiros passos: nome e sessão, estado, QR de 240 px e instruções. É a view do ChannelCard em modo compacto, que cuida de conectar, do poll e do QR. --}}
<div class="flex flex-col gap-5">
    @if ($status !== \App\Enums\ChannelStatus::WORKING)
        <div data-channel-poll wire:key="channel-poll-{{ $channel->id }}" wire:poll.5s="refreshStatus" hidden></div>
    @endif

    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-ink">{{ $channel->name }}</p>
            @if ($channel->waha_session !== $channel->name)
                <p class="truncate text-xs text-ink-3">Sessão <span class="font-mono">{{ $channel->waha_session }}</span></p>
            @endif
        </div>
        {{-- Anuncia o estado quando ele muda (Aguardando QR, Conectado…). --}}
        <div role="status" class="shrink-0">
            <x-status-badge :tone="$tone">{{ $label }}</x-status-badge>
        </div>
    </div>

    @if (! $inactive && $status === \App\Enums\ChannelStatus::SCAN_QR_CODE && $qrValue)
        <div wire:key="qr-{{ md5($qrValue) }}" data-testid="channel-qr" x-data="channelQr($wire, @js($qrValue), @js(\App\Settings\CompanySettings::logoUrl()), 240)" class="self-center">
            <div wire:ignore x-ref="canvas" class="size-[258px] rounded-[10px] border border-line bg-white p-[8px] [&>canvas]:size-full" role="img" aria-label="QR do WhatsApp"></div>
        </div>
    @elseif (! $inactive && $status === \App\Enums\ChannelStatus::SCAN_QR_CODE && $qr)
        <img src="{{ $qr }}" alt="QR do WhatsApp" class="size-[258px] self-center rounded-[10px] border border-line bg-white p-[8px]">
    @else
        <div class="grid size-[258px] place-items-center self-center rounded-[10px] border border-line bg-canvas text-ink-3" aria-hidden="true">
            <flux:icon.qr-code class="size-10" />
        </div>
    @endif

    <ol class="list-decimal space-y-1 ps-5 text-sm leading-relaxed text-ink-2">
        <li>Abra o WhatsApp no celular.</li>
        <li>Toque em Aparelhos conectados › Conectar aparelho.</li>
        <li>Aponte a câmera para o QR.</li>
    </ol>

    @if ($status === \App\Enums\ChannelStatus::SCAN_QR_CODE && ! $qrValue && ! $qr)
        <p class="text-xs text-ink-3">Aguardando o QR do WAHA…</p>
    @elseif ($status === \App\Enums\ChannelStatus::SCAN_QR_CODE)
        <p class="text-xs text-ink-3">O QR é renovado sozinho; se não ler a tempo, gere outro.</p>
    @endif

    @if ($status !== \App\Enums\ChannelStatus::WORKING)
        <flux:button type="button" :variant="$status === \App\Enums\ChannelStatus::SCAN_QR_CODE ? 'filled' : 'primary'" wire:click="connect" wire:loading.attr="disabled" class="w-full">
            {{ $status === \App\Enums\ChannelStatus::SCAN_QR_CODE ? 'Gerar outro QR' : 'Gerar QR' }}
        </flux:button>
    @endif

    @if ($errorMessage)
        <div class="flex items-start gap-2 rounded-[10px] border border-danger/30 bg-danger/5 px-3 py-2 text-xs text-danger" role="alert">
            <flux:icon.exclamation-circle variant="mini" class="mt-px size-4 shrink-0" />
            <p>{{ $errorMessage }}</p>
        </div>
    @endif
</div>
