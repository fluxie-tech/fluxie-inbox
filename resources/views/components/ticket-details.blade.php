@props(['ticket', 'tz', 'panel' => false, 'readonly' => false, 'canTransfer' => false, 'canClose' => false, 'events' => null, 'timeline' => null])

{{-- Painel de detalhes: o estado (`details`, `sheet`) vive no x-data da tela que o contém. Com `panel` (o painel de 640 px do Histórico) os detalhes só abrem como folha, por cima do painel (o `contain: layout` do painel é o bloco dela). Em tela pequena abre por cima da conversa: abaixo de `lg` como folha de baixo (classe `sheet`, com véu próprio que a fecha ao toque), de `lg` a `xl` em tela cheia.
     Coluna flex de rolagem com `p-4`: o rodapé de ações do cartão do contato (`sticky -bottom-4 -mx-4 -mb-4`) depende desse `p-4`; se mudar o padding, mude os negativos.
     Bloco Atendimento nos dois (setor, responsável, canal e aberto em; na Inbox o protocolo fica no cabeçalho da conversa, no Histórico a folha cobre o cabeçalho e ele volta ao bloco); Encerrado em, Motivo e Resumo só quando existem.
     Ele fica entre as Etiquetas da conversa e as do contato: o `contact-card` desenha a parte de cima, o slot e a parte de baixo.
     Aviso de SLA no topo do painel, só na Inbox, com a mesma condição e o mesmo texto do cabeçalho. --}}
{{-- Véu da folha: irmão do painel (fora do `overflow` dele), só abaixo de `lg`; o toque nele fecha a folha. --}}
<div x-show="sheet" x-cloak aria-hidden="true" class="fixed inset-0 z-40 bg-black/40 lg:hidden" x-on:click="sheet = false"></div>
<aside
    id="ticket-details"
    aria-label="Detalhes da conversa"
    class="overflow-y-auto bg-surface p-4"
    x-bind:class="sheet ? 'sheet flex flex-col fixed inset-0 z-40' : {{ $panel ? "'hidden'" : "(details ? 'hidden border-s border-line xl:flex xl:flex-col' : 'hidden')" }}"
    x-trap="trapped"
    x-bind:data-pending="pendingAttr"
    x-on:modal-open.window="modal = true"
    x-on:close.window.capture="modalClosed"
    x-on:keydown.escape="closeSheet($event)"
    x-on:sheet-close="sheet = false"
>
    @unless ($panel)
        <x-conversation-skeleton details />
    @endunless

    {{-- Cabeçalho da folha: de quem é a conversa e o X (a alça também fecha). --}}
    <div @class(['mb-3 flex shrink-0 items-center justify-between gap-2', 'xl:hidden' => ! $panel])>
        {{-- O protocolo junto do nome: de `lg` a `xl` a folha cobre a tela inteira, cabeçalho da conversa incluído. --}}
        <div class="min-w-0">
            <p class="truncate text-base font-semibold text-ink">{{ $ticket->contact->label() }}</p>
            <p class="font-mono text-xs text-ink-3" data-testid="sheet-protocol">{{ $ticket->protocol }}</p>
        </div>
        <flux:button size="sm" variant="subtle" icon="x-mark" class="shrink-0" aria-label="Fechar detalhes" x-on:click="sheet = false" />
    </div>

    @if (! $readonly && $ticket->status !== \App\Enums\TicketStatus::ENCERRADO && $ticket->waiting_since !== null && $ticket->sla_due_at !== null)
        @php($slaState = $ticket->slaState())
        @php($breached = $slaState === 'estourou')
        @php($when = app(\App\Services\Inbox\BusinessHours::class)->whenLabel($ticket->sla_due_at, now()))
        {{-- Sem `role="status"`: o anúncio ao leitor de tela fica só na região viva do SLA do cabeçalho (`header.blade.php`). --}}
        <div data-testid="details-sla" @class(['mb-3 flex shrink-0 items-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-semibold', 'bg-danger/10 text-danger' => $breached, 'bg-warn/10 text-warn' => $slaState === 'perto', 'bg-muted text-ink-2' => $slaState === null])>
            <flux:icon :icon="$breached ? 'exclamation-triangle' : 'clock'" variant="micro" class="size-3.5 shrink-0" aria-hidden="true" />
            {{ $breached ? 'Atrasada: venceu '.$when : 'Responder até '.$when }}
        </div>
    @endif

    {{-- Atendimento e Linha do tempo vão como slot do cartão: ele os desenha entre a parte de cima (Contato, Etiquetas da conversa) e a de baixo (Etiquetas do contato, Atendimentos), e assim a ordem do DOM (e da tabulação) é a da tela. --}}
    <livewire:contacts.contact-card :contact-id="$ticket->contact_id" :compact="true" :readonly="$readonly" :current-ticket-id="$ticket->id" :key="'contact-'.$ticket->contact_id">
        <x-disclosure title="Atendimento" remember="ticket" testid="details-ticket">
            <dl class="space-y-2.5">
                @foreach (array_filter([
                    // No Histórico a folha cobre o cabeçalho do painel, que tem o protocolo; na Inbox ele fica à vista no cabeçalho da conversa.
                    'Protocolo' => $panel ? $ticket->protocol : null,
                    'Setor' => $ticket->sector?->name ?? 'Fila geral',
                    'Responsável' => $ticket->assignee?->name ?? 'Não atribuído',
                    // Com mais de um número ativo, o nome do canal leva o número: abaixo de `lg` o cabeçalho da conversa não o mostra.
                    'Canal' => $ticket->channel->name.(\App\Services\Inbox\ChannelNumber::isShown() ? ' · '.($ticket->channel->phoneLabel() ?? 'sem número') : ''),
                    'Aberto em' => $ticket->opened_at->timezone($tz)->format('d/m/Y H:i'),
                    'Encerrado em' => $ticket->closed_at?->timezone($tz)->format('d/m/Y H:i'),
                    'Motivo' => $ticket->closeReason?->name ?? $ticket->closed_reason?->screenLabel(),
                ], fn ($value) => $value !== null) as $label => $value)
                    <div class="space-y-0.5">
                        <dt class="text-xs text-ink-3">{{ $label }}</dt>
                        <dd @class(['text-sm font-medium break-words text-ink', 'font-mono' => $label === 'Protocolo', 'tabular-nums' => in_array($label, ['Aberto em', 'Encerrado em'], true)])>{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>

            @if ($ticket->close_summary)
                <h2 class="mt-4 text-xs font-semibold text-ink-3">Resumo do atendimento</h2>
                <p class="mt-1 text-sm break-words whitespace-pre-wrap text-ink">{{ $ticket->close_summary }}</p>
            @endif
        </x-disclosure>

        @if ($events !== null && $timeline !== null)
            <x-disclosure title="Linha do tempo" :open="false" remember="timeline" testid="details-timeline">
                <ol class="space-y-2 text-xs">
                    @forelse ($events as $event)
                        <li wire:key="event-{{ $event->id }}">
                            <span class="tabular-nums text-xs text-ink-3">{{ $event->created_at->timezone($tz)->format('d/m H:i') }}</span>
                            <span class="text-ink">{{ $timeline->sentence($event) }}</span>
                        </li>
                    @empty
                        <li class="text-ink-3">Nada registrado.</li>
                    @endforelse
                </ol>
                </x-disclosure>
        @endif
    </livewire:contacts.contact-card>

    {{-- Só abaixo de `lg`, onde o cabeçalho não tem os botões (decisão 5): uma barra presa ao pé da folha, perto do polegar. Tocar fecha a folha e abre a
         da ação; o foco volta à conversa em `ticketDetails.actionClosed`. Nunca no Histórico (só leitura). Os negativos casam com o fundo da folha (`aside.sheet` em app.css: 1rem e a área segura do aparelho). --}}
    @if (! $readonly && ($canTransfer || $canClose))
        <div class="sticky -bottom-[calc(1rem+env(safe-area-inset-bottom,0px))] z-10 -mx-4 -mb-[calc(1rem+env(safe-area-inset-bottom,0px))] mt-auto flex shrink-0 gap-2 border-t border-line bg-surface p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] lg:hidden">
            @if ($canTransfer)
                <flux:button data-testid="sheet-transfer" size="sm" icon="arrows-right-left" class="h-12 sheet-action flex-1" wire:click="openPanel('transfer')" x-on:click="actionOpened()">Transferir</flux:button>
            @endif
            @if ($canClose)
                <flux:button data-testid="sheet-close" size="sm" icon="check-circle" class="h-12 sheet-action flex-1" wire:click="openPanel('close')" x-on:click="actionOpened()">Encerrar</flux:button>
            @endif
        </div>
    @endif
</aside>
