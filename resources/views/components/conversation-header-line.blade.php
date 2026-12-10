@props(['ticket', 'tz', 'showChannel' => false])

{{-- A linha de baixo do cabeçalho da conversa (Inbox e Histórico): protocolo (mono), telefone, canal, setor e responsável; o que o chamador põe no slot (a espera, no Inbox) fecha a linha. --}}
@php
    $phone = $ticket->contact->phoneLabel();
    $channelPart = $ticket->channel->name.($showChannel ? ' · '.($ticket->channel->phoneLabel() ?? 'sem número') : '');
    $line = $ticket->protocol.' · '.$phone.' · '.$channelPart;
@endphp
{{-- `div`, não `p`: o conteúdo do tooltip do Flux é um bloco, e bloco dentro de `p` faz o navegador fechar o `p` antes dele. --}}
{{-- Sempre na própria linha: o cabeçalho tem a mesma altura em todo ticket e as ações não pulam. Em coluna estreita os itens descem de linha inteiros (`flex-wrap`) em vez de rolar de lado; o canal (`flex-1`) nunca força a quebra: corta com reticências. --}}
<div data-testid="header-line" data-line="{{ $line }}" title="{{ $line }}" class="flex min-w-0 flex-1 basis-full flex-wrap items-baseline gap-x-1.5 gap-y-0.5 text-xs text-ink-3 tabular-nums">
    <flux:tooltip content="Aberto em {{ $ticket->opened_at->timezone($tz)->format('d/m/Y H:i') }}"><span tabindex="0" class="inline-flex min-h-6 shrink-0 items-center font-mono whitespace-nowrap">{{ $ticket->protocol }}</span></flux:tooltip>
    <span aria-hidden="true">·</span>
    <span data-testid="header-line-phone" class="shrink-0 whitespace-nowrap">{{ $phone }}</span>
    {{-- Protocolo e telefone nunca cortam; em coluna estreita (abaixo de @xl) o canal sai da vista (`sr-only`, o leitor de tela ainda o lê) e fica no `title`, no card da fila e nos detalhes. --}}
    <span class="@max-xl:sr-only" aria-hidden="true">·</span>
    <span data-testid="header-line-channel" class="min-w-0 truncate @max-xl:sr-only">{{ $channelPart }}</span>
    <span aria-hidden="true">·</span>
    <span data-testid="header-sector" title="Setor: {{ $ticket->sector?->name ?? 'Fila geral' }}" class="max-w-full shrink-0 truncate text-ink-2"><span class="sr-only">Setor: </span>{{ $ticket->sector?->name ?? 'Fila geral' }}</span>
    <span aria-hidden="true">·</span>
    <span data-testid="header-assignee" title="Responsável: {{ $ticket->assignee?->name ?? 'Não atribuído' }}" class="max-w-full shrink-0 truncate text-ink-2"><span class="sr-only">Responsável: </span>{{ $ticket->assignee?->name ?? 'Não atribuído' }}</span>
    {{ $slot }}
</div>
