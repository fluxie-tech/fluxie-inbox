@php
    $unreadLabel = $unread.' '.($unread === 1 ? 'alerta não visto' : 'alertas não vistos');
    $tones = ['danger' => 'bg-danger/10 text-danger', 'warn' => 'bg-warn-soft text-warn', 'accent' => 'bg-accent/10 text-accent-content'];
@endphp

<div class="relative" x-data="alertBell" @keydown.escape.window.capture="escape" @click.outside="open = false">
    {{-- O menu lateral rola (overflow) e cortaria o painel: ele é `fixed`, posicionado pelo botão. --}}
    <button type="button" x-ref="trigger" @click="toggle($event)" :aria-expanded="open" aria-haspopup="true" aria-describedby="alerts-audio-status"
        class="relative flex size-10 items-center justify-center rounded-lg text-ink-2 hover:bg-muted hover:text-ink">
        <flux:icon.bell variant="micro" class="size-4" />
        {{-- `wire:ignore`: o alerts.js manda no `hidden` (som do navegador); o morph do Livewire não pode devolver o do servidor. --}}
        <span data-audio-icon hidden wire:ignore aria-hidden="true" class="absolute -end-1 -bottom-1 flex size-4 items-center justify-center rounded-full bg-warn-soft text-warn">
            <flux:icon.speaker-x-mark variant="micro" class="size-3" />
        </span>
        {{-- Qualquer estado de "Agora" (canal caído, SLA estourado, sem conexão): ponto vermelho de 8 px, fora do número dos não vistos. --}}
        <span x-show="hasProblem" x-cloak wire:ignore aria-hidden="true" class="absolute start-2 top-2 size-2 rounded-full bg-danger ring-2 ring-canvas"></span>
        {{-- Nome acessível: "problema ativo" separado do número de não vistos. --}}
        <span class="sr-only">Alertas{{ $unread > 0 ? ', '.$unreadLabel : '' }}<span x-show="hasProblem" x-cloak wire:ignore>, problema ativo</span></span>
        @if ($unread > 0)
            <span class="absolute -end-1 -top-1 flex min-w-4 items-center justify-center rounded-full bg-accent px-1 text-xs leading-4 font-bold text-accent-foreground" aria-hidden="true" x-data="countTo" data-count-to="{{ $unread > 9 ? '9+' : $unread }}"><span data-count-live wire:ignore>{{ $unread > 9 ? '9+' : $unread }}</span></span>
        @endif
    </button>
    {{-- Anuncia "Som desligado" ao aparecer o ícone (o `aria-label` do botão venceria um texto dentro dele); o alerts.js escreve o texto. --}}
    {{-- O `aria-label` do botão não é anunciado quando muda: este texto, dentro do componente (o morph o troca), é o que o leitor de tela lê. --}}
    <span role="status" class="sr-only">@if ($unread > 0){{ $unreadLabel }}@endif</span>
    <span id="alerts-audio-status" role="status" aria-live="polite" class="sr-only" wire:ignore></span>

    <div x-show="open" x-cloak x-transition:enter="transition duration-(--duration-fast) ease-(--ease-out)" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition duration-(--duration-fast) ease-(--ease-out) pointer-events-none" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" :style="menuStyle" class="origin-top-left fixed z-50 w-96 max-w-[calc(100vw-1rem)] overflow-hidden rounded-xl border border-line bg-surface text-ink shadow-xl" role="dialog" aria-label="Alertas">
        <div class="flex items-center justify-between border-b border-line px-3.5 py-3">
            <p class="text-sm font-bold">Alertas <span class="ms-1 text-xs font-normal text-ink-3">{{ $listedUnread }} {{ $listedUnread === 1 ? 'novo' : 'novos' }}</span></p>
            @if ($unread > 0)
                <flux:button type="button" size="xs" variant="ghost" wire:click="markAllRead">Marcar todas como lidas</flux:button>
            @endif
        </div>

        {{-- "Agora": o que continua errado neste instante; vem do store do navegador, some sozinho ao resolver e não tem "lido" nem botão de fechar. --}}
        <section x-show="hasProblem" x-cloak wire:ignore aria-label="Agora" class="border-b border-line">
            <p class="px-3.5 pt-2.5 text-xs font-semibold text-ink-3">Agora</p>
            <ul class="divide-y divide-line">
                <li x-show="showWhatsapp" x-cloak class="px-3.5 py-2.5">
                    <div class="flex items-start gap-2.5">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-danger/10 text-danger">
                            <flux:icon.exclamation-triangle variant="micro" class="size-3.5" />
                        </span>
                        <span class="min-w-0 flex-1 pt-1 text-sm font-semibold" x-text="whatsappText"></span>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2 ps-9.5">
                        <flux:button type="button" size="xs" variant="filled" @click="mute(15)">Silenciar som 15 min</flux:button>
                        <flux:button type="button" size="xs" variant="filled" @click="mute(60)">Silenciar som 1 h</flux:button>
                        @if (auth()->user()?->isAdmin())
                            <flux:button size="xs" variant="filled" :href="route('configuracoes.canais')" wire:navigate>Ver canais</flux:button>
                        @endif
                    </div>
                    <p role="status" class="mt-1.5 ps-9.5 text-xs text-ink-2" x-text="mutedText"></p>
                </li>
                <li x-show="showConnection" x-cloak class="px-3.5 py-2.5">
                    <div class="flex items-start gap-2.5">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-danger/10 text-danger">
                            <flux:icon.exclamation-triangle variant="micro" class="size-3.5" />
                        </span>
                        <span class="min-w-0 flex-1 pt-1 text-sm font-semibold">Sem conexão com o servidor</span>
                    </div>
                </li>
                <li x-show="showSla" x-cloak class="px-3.5 py-2.5">
                    <div class="flex items-start gap-2.5">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-danger/10 text-danger">
                            <flux:icon.exclamation-triangle variant="micro" class="size-3.5" />
                        </span>
                        <span class="min-w-0 flex-1 pt-1 text-sm font-semibold" x-text="slaText"></span>
                    </div>
                    <div class="mt-2 ps-9.5">
                        <flux:button size="xs" variant="filled" :href="route('inbox', ['atrasada' => 1])" wire:navigate data-testid="bell-sla-open">Abrir a mais atrasada</flux:button>
                    </div>
                </li>
            </ul>
            <p class="border-t border-line px-3.5 pt-2.5 text-xs font-semibold text-ink-3">Recentes</p>
        </section>

        <ul class="max-h-96 divide-y divide-line overflow-y-auto">
            @forelse ($items as $item)
                <li wire:key="alert-{{ $item['id'] }}">
                    <button type="button" wire:click="open('{{ $item['id'] }}')" class="flex w-full items-start gap-2.5 px-3.5 py-2.5 text-start hover:bg-canvas">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full {{ $tones[$item['tone']] }}">
                            <flux:icon :name="$item['icon']" variant="micro" class="size-3.5" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold">{{ $item['title'] }}</span>
                            @if ($item['detail'] !== '')
                                <span class="block truncate text-xs text-ink-3">{{ $item['detail'] }}</span>
                            @endif
                            <time datetime="{{ $item['at'] }}" class="block text-xs text-ink-3">{{ $item['time'] }}</time>
                        </span>
                        @if ($item['unread'])
                            <span class="mt-1 size-2 shrink-0 rounded-full bg-accent"><span class="sr-only">não lido</span></span>
                        @endif
                    </button>
                </li>
            @empty
                <li><x-empty-state compact icon="bell" title="Nenhum alerta nos últimos 7 dias." /></li>
            @endforelse
        </ul>

        <div data-audio-row hidden wire:ignore class="flex items-center gap-2 border-t border-line bg-warn-soft px-3.5 py-2 text-xs text-ink">
            <flux:icon.speaker-x-mark variant="micro" class="size-3.5 shrink-0" />
            <p class="min-w-0 flex-1"><strong>Som desligado neste navegador</strong></p>
            <flux:button size="xs" variant="primary" id="alerts-audio-enable" class="shrink-0">Ativar som</flux:button>
        </div>

        <p class="border-t border-line px-3.5 py-2.5 text-center text-xs text-ink-3">Os alertas ficam guardados por 7 dias</p>
    </div>
</div>
