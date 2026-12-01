@props(['inset' => false])

@php($edge = $inset ? '-mx-6 -mt-6 mb-6 lg:-mx-8 lg:-mt-8' : '')

{{-- Alertas que só o navegador sabe (sem conexão com o servidor; som bloqueado). As regiões existem antes do texto, para o leitor de tela anunciar. --}}
<div role="alert" aria-live="assertive">
    <div id="alerts-offline" hidden data-dismiss="offline" data-signature="0" class="{{ $edge }} flex items-center gap-3 max-sm:flex-wrap bg-danger px-5 py-1.5 text-xs text-danger-foreground">
        <flux:icon.exclamation-triangle variant="mini" class="size-4 shrink-0" />
        <p class="min-w-0 flex-1 sm:truncate" title="Sem conexão com o servidor · as mensagens novas não chegam nesta tela até a conexão voltar. Ela tenta de novo sozinha."><strong>Sem conexão com o servidor</strong> · as mensagens novas não chegam nesta tela até a conexão voltar. Ela tenta de novo sozinha.</p>
        <x-alert-dismiss label="Dispensar aviso de falta de conexão" class="text-danger-foreground! hover:bg-white/10!" />
    </div>
</div>
