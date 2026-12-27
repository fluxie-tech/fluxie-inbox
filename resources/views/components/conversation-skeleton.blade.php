{{-- Espera da conversa clicada (cabeçalho, bolhas e rodapé) e dos Detalhes (`details`): cobre a coluna enquanto o ticket não chega (store `openTicket.pending`). O nome e a foto são os de verdade, lidos do card no clique (`openTicket.contact`), no lugar em que a tela pronta os mostra; o resto é barra, igual para toda conversa. Aparece no clique; o `x-bind:hidden` (e não `x-show`, que mostra só no `requestAnimationFrame` seguinte) o põe no mesmo quadro da coluna. Escondido do leitor de tela: quem avisa é o `role="status"` da conversa (`pendingText`), irmão da coluna. Na espera a coluna fica `inert` (o Tab não chega ao que o esqueleto cobre). --}}
@props(['details' => false])

@php
    // [da equipe, primeira do grupo, larguras das linhas]: o que não cabe é cortado em cima, como na conversa rolada até o fim.
    $bubbles = [
        [false, true, ['w-56', 'w-32']], [true, true, ['w-64']], [false, true, ['w-40']], [false, false, ['w-72', 'w-60', 'w-24']],
        [true, true, ['w-72', 'w-44']], [true, false, ['w-36']], [false, true, ['w-64']], [true, true, ['w-52', 'w-28']],
        [false, true, ['w-44']], [false, false, ['w-64', 'w-36']], [true, true, ['w-72', 'w-56']], [false, true, ['w-32']], [true, true, ['w-60']],
    ];
@endphp

<div x-cloak x-bind:hidden="! pending" data-skeleton data-pending-skeleton aria-hidden="true" {{ $attributes->class(['skeleton-fade absolute inset-0 z-10 flex flex-col overflow-hidden', $details ? 'bg-surface p-4' : 'bg-talk']) }}>
    @if ($details)
        <div class="skeleton mt-3.5 h-3 w-16"></div>
        <div class="mt-3 flex items-center gap-3">
            <span class="queue-avatar size-18! text-2xl!">
                <span x-text="$store.openTicket.contact.initials"></span>
                <template x-for="src in $store.openTicket.contact.photos" x-bind:key="src"><img x-bind:src="src" alt=""></template>
            </span>
            <div class="min-w-0 flex-1">
                <p data-testid="wait-name" class="text-base font-semibold break-words text-ink" x-text="$store.openTicket.contact.name"></p>
                <div class="skeleton mt-1.5 h-2.5 w-2/3"></div>
            </div>
        </div>
        <div class="skeleton mt-5 h-2.5 w-1/5"></div>
        <div class="skeleton mt-2 h-3.5 w-2/5"></div>
        <div class="mt-12 flex gap-2"><div class="skeleton h-6 flex-1"></div><div class="skeleton h-6 flex-1"></div></div>
        @foreach ([['h-8 w-full', 2], ['h-3.5 w-2/5', 4]] as [$field, $count])
            <div class="skeleton mt-6 h-3 w-1/4"></div>
            @for ($i = 0; $i < $count; $i++)
                <div class="skeleton mt-4 h-2.5 w-1/5"></div>
                <div class="skeleton mt-2 {{ $field }}"></div>
            @endfor
        @endforeach
    @else
        <div data-wait-header class="shrink-0 border-b border-line bg-surface px-3 py-1.5 lg:px-4 lg:py-2">
            <div class="flex items-center gap-x-2 max-lg:min-h-11 lg:gap-x-3">
                <div class="size-8 shrink-0 lg:hidden"></div>
                <span class="queue-avatar max-sm:hidden!">
                    <span x-text="$store.openTicket.contact.initials"></span>
                    <template x-for="src in $store.openTicket.contact.photos" x-bind:key="src"><img x-bind:src="src" alt=""></template>
                </span>
                <div class="min-w-0 flex-1">
                    <p data-testid="wait-name" class="truncate text-base font-semibold text-ink max-sm:leading-5" x-text="$store.openTicket.contact.name"></p>
                    <div class="flex h-5 items-center sm:hidden"><div class="skeleton h-4 w-24 rounded-full!"></div></div>
                </div>
            </div>
            <div class="flex h-6 items-center lg:h-6.5"><div class="skeleton h-2.5 w-1/2"></div></div>
        </div>
        <div class="flex min-h-0 flex-1 flex-col justify-end overflow-hidden px-2 py-4 sm:px-4">
            @foreach ($bubbles as [$out, $first, $lines])
                <div @class(['msg-row shrink-0', 'msg-row--out' => $out, 'msg-row--cont' => ! $first])>
                    <div @class(['bubble', 'bubble--out' => $out, 'bubble--tail' => $first])>
                        <div class="space-y-2 px-2 py-1.5">
                            @foreach ($lines as $width)
                                <div class="skeleton h-3 max-w-full {{ $width }}"></div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="h-[157px] shrink-0 border-t border-line bg-surface p-3 lg:h-[105px]">
            <div class="skeleton h-8 w-56 rounded-full!"></div>
            <div class="skeleton mt-2 h-10 w-full rounded-lg!"></div>
        </div>
    @endif
</div>
