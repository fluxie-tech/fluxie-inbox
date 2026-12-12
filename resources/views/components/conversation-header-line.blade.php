@props(['ticket', 'tz', 'showChannel' => false])

{{-- A linha de baixo do cabeçalho da conversa (Inbox e Histórico): protocolo (mono), telefone, canal, setor e responsável; o que o chamador põe no slot (a espera, no Inbox) fecha a linha. --}}
@php
    $phone = $ticket->contact->phoneLabel();
    $channelPart = $ticket->channel->name.($showChannel ? ' · '.($ticket->channel->phoneLabel() ?? 'sem número') : '');
    $line = $ticket->protocol.' · '.$phone.' · '.$channelPart;
@endphp
{{-- `div`, não `p`: o conteúdo do tooltip do Flux é um bloco, e bloco dentro de `p` faz o navegador fechar o `p` antes dele. --}}
{{-- Abaixo de `lg` a linha é uma só (protocolo e o que o chamador põe no slot, a espera): telefone, canal, setor e responsável saem (`max-lg:hidden`) e ficam na folha de detalhes. --}}
{{-- Cada item é inteiro: o que não cabe na linha desce para a segunda (`flex-wrap`) antes de qualquer corte; só um item maior que a coluna inteira encolhe com reticências (`max-w-full truncate`). O separador "·" é de cada item (`before`) e fica pendurado no vão à esquerda dele: quando o item desce para a segunda linha o vão cai fora da caixa e o ponto é cortado (`overflow-x-clip`), então nunca sobra um no fim nem no começo da linha. --}}
<div data-testid="header-line" data-line="{{ $line }}" title="{{ $line }}" {{ $attributes->class(['flex min-w-0 flex-1 basis-full flex-wrap items-baseline max-lg:flex-nowrap max-lg:overflow-hidden lg:overflow-x-clip gap-x-3.5 text-xs text-ink-3 tabular-nums']) }}>
    <flux:tooltip content="Aberto em {{ $ticket->opened_at->timezone($tz)->format('d/m/Y H:i') }}"><span tabindex="0" class="ms-0.5 inline-flex min-h-6 shrink-0 items-center font-mono whitespace-nowrap [@media(hover:none)]:-my-2.5 [@media(hover:none)]:min-h-11">{{ $ticket->protocol }}</span></flux:tooltip>
    <span data-testid="header-line-phone" class="relative before:absolute before:end-[calc(100%+0.3125rem)] before:content-['·'] shrink-0 whitespace-nowrap max-lg:hidden">{{ $phone }}</span>
    {{-- Em coluna estreita (abaixo de @xl) o canal sai da vista (`sr-only`, o leitor de tela ainda o lê) e fica no `title`, no card da fila e nos detalhes. --}}
    <span data-testid="header-line-channel" class="relative before:absolute before:end-[calc(100%+0.3125rem)] before:content-['·'] max-w-full min-w-0 whitespace-nowrap max-lg:hidden @max-xl:sr-only"><span class="block truncate">{{ $channelPart }}</span></span>
    <span data-testid="header-sector" title="Setor: {{ $ticket->sector?->name ?? 'Fila geral' }}" class="relative before:absolute before:end-[calc(100%+0.3125rem)] before:content-['·'] max-lg:hidden max-w-full min-w-0 whitespace-nowrap text-ink-2"><span class="block truncate"><span class="sr-only">Setor: </span>{{ $ticket->sector?->name ?? 'Fila geral' }}</span></span>
    <span data-testid="header-assignee" title="Responsável: {{ $ticket->assignee?->name ?? 'Não atribuído' }}" class="relative before:absolute before:end-[calc(100%+0.3125rem)] before:content-['·'] max-lg:hidden max-w-full min-w-0 whitespace-nowrap text-ink-2"><span class="block truncate"><span class="sr-only">Responsável: </span>{{ $ticket->assignee?->name ?? 'Não atribuído' }}</span></span>
    {{ $slot }}
</div>
