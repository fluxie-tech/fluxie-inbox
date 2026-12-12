{{-- A folha do atendimento anterior (só leitura): abre por cima da conversa, sem trocar o ticket do Inbox. O gatilho (contact-card-compact-more) abre o modal na hora e avisa este componente, que lê o ticket; a transcrição é a do Histórico (`inbox.transcript` com `readonly`). --}}
@php
    $tz = config('app.display_timezone');
@endphp

{{-- `absolute`: a raiz fica fora do fluxo, senão o wrapper do Livewire vira uma célula a mais na grade da Fila (como em new-conversation). --}}
<div class="absolute">
    {{-- 640 px a partir de `lg` (a largura do painel do Histórico); abaixo é a folha da Fase 3 (sheet-history.js). Sem padding do flyout: o cabeçalho, a conversa e o rodapé ocupam a altura toda. --}}
    <flux:modal name="previous-ticket" variant="flyout" position="right" class="sheet w-full p-0! max-lg:max-w-none lg:max-w-[40rem]" data-testid="previous-ticket-sheet" :closable="false" wire:close="hide">
        <x-flyout-close />

        {{-- O `inboxModal` dá ao diálogo o nome do primeiro h2 com id (o Flux não dá); não há campo, então nada barra o Esc. --}}
        <div x-data="inboxModal" class="contents">
        {{-- O evento chega como `$wire.call('__dispatch', …)` (Livewire): é esse o nome que o `wire:target` casa, e não `show`. --}}
        <x-loading-region target="__dispatch">
            <x-slot:skeleton><x-skeleton-rows shape="table" :rows="10" /></x-slot:skeleton>

            {{-- `autofocus` + `tabindex="-1"`: ao abrir, o foco entra no diálogo (o leitor de tela lê o nome dele pelo `aria-labelledby`) em vez de ficar no body. --}}
            <div tabindex="-1" autofocus @if ($ticket === null && $ticketId === null) aria-busy="true" @endif class="flex h-[80dvh] min-h-0 flex-col outline-none lg:h-dvh">
                @if ($ticket)
                    <header class="space-y-1 border-b border-line bg-surface pe-14 ps-4 pb-3 pt-5 lg:pt-4">
                        <h2 id="previous-ticket-title" class="font-mono text-base font-semibold text-ink"><span class="sr-only">Atendimento anterior </span>{{ $ticket->protocol }}</h2>
                        <p class="text-xs text-ink-2">
                            Aberto em {{ $ticket->opened_at->timezone($tz)->format('d/m/Y \à\s H:i') }}
                            · encerrado em {{ $ticket->closed_at?->timezone($tz)->format('d/m/Y \à\s H:i') }}@if ($closer) por {{ $closer }}@endif
                        </p>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-2">
                            <span><span class="sr-only">Setor: </span>{{ $ticket->sector?->name ?? 'Fila geral' }}</span>
                            @if ($ticket->closeReason)
                                <x-status-badge tone="neutral">{{ $ticket->closeReason->name }}</x-status-badge>
                            @elseif ($ticket->closed_reason)
                                <x-status-badge tone="neutral">{{ $ticket->closed_reason->label() }}</x-status-badge>
                            @endif
                        </div>
                        @if ($ticket->close_summary)
                            <p class="text-xs break-words whitespace-pre-wrap text-ink-3">{{ $ticket->close_summary }}</p>
                        @endif
                    </header>

                    @if ($hasMore)
                        <div class="border-b border-warn-line bg-warn-soft px-4 py-2 text-xs text-warn" role="status">
                            Mostrando as últimas {{ $limit }} mensagens desta conversa.
                        </div>
                    @endif

                    {{-- A mesma coluna rolável do Histórico: a conversa começa colada embaixo. --}}
                    <div class="flex min-h-0 flex-1 flex-col-reverse overflow-y-auto bg-talk px-4 py-4">
                        <div data-testid="reading-column" class="w-full has-[[data-empty-state]]:flex has-[[data-empty-state]]:min-h-full has-[[data-empty-state]]:flex-col">
                            @include('livewire.inbox.transcript', ['conversation' => $conversation, 'quoted' => $quoted, 'tz' => $tz, 'readonly' => true])
                        </div>
                    </div>

                    <footer class="flex justify-end border-t border-line bg-surface px-4 py-2 max-lg:pb-[calc(0.5rem+env(safe-area-inset-bottom,0px))]">
                        {{-- `wire:navigate` dispara `livewire:navigate`, e o sheet-history.js fecha a folha antes de a tela trocar (`leaveDialog`). --}}
                        <flux:button size="sm" variant="subtle" icon-trailing="arrow-top-right-on-square" :href="route('historico', ['ticketId' => $ticket->id])" wire:navigate>Abrir no Histórico</flux:button>
                    </footer>
                @else
                    <h2 id="previous-ticket-title" class="px-4 pb-1 pt-5 text-base font-semibold text-ink lg:pt-4">Atendimento anterior</h2>
                    @if ($ticketId !== null)
                        <p role="status" class="px-4 text-sm text-ink-2">Este atendimento não está disponível.</p>
                    @else
                        {{-- Antes de o ticket chegar a folha já mostra o esqueleto (no primeiro quadro, sem esperar o atraso do loading-region); o aria-busy da raiz acompanha, em vez de entrar ~170 ms depois com o wire:loading. --}}
                        <div aria-hidden="true" class="px-4 pt-3"><x-skeleton-rows shape="table" :rows="10" /></div>
                    @endif
                @endif
            </div>
        </x-loading-region>
        </div>
    </flux:modal>
</div>
