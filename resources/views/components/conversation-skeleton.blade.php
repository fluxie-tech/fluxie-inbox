{{-- Esqueleto da conversa (cabeçalho, bolhas e rodapé) e dos Detalhes (`details`): cobre a coluna enquanto o ticket clicado não chega (store `openTicket.pending`). Aparece depois do atraso do app.css; o `x-bind:hidden` (e não `x-show`, que mostra só no `requestAnimationFrame` seguinte) o põe no mesmo quadro da coluna; abaixo de `lg` a Fila já saiu, então aparece na hora. Escondido do leitor de tela: quem avisa é o `role="status"` da conversa (`pendingText`), irmão da coluna. Na espera a coluna fica `inert` (o Tab não chega ao que o esqueleto cobre). --}}
@props(['details' => false])

<div x-cloak x-bind:hidden="! pending" data-skeleton data-pending-skeleton aria-hidden="true" {{ $attributes->class(['pending-skeleton skeleton-fade absolute inset-0 z-10 flex flex-col overflow-hidden', $details ? 'bg-surface p-4' : 'bg-canvas']) }}>
    @if ($details)
        <div class="flex items-center gap-3">
            <div class="skeleton size-12 shrink-0 rounded-full"></div>
            <div class="flex-1 space-y-2">
                <div class="skeleton h-4 w-2/3"></div>
                <div class="skeleton h-3 w-1/2"></div>
            </div>
        </div>
        @foreach ([5, 4] as $lines)
            <div class="mt-6 space-y-3">
                <div class="skeleton h-3 w-1/4"></div>
                @for ($i = 0; $i < $lines; $i++)
                    <div class="space-y-1.5">
                        <div class="skeleton h-2.5 w-1/5"></div>
                        <div class="skeleton h-3.5 w-3/5"></div>
                    </div>
                @endfor
            </div>
        @endforeach
    @else
        <div class="flex h-20 shrink-0 items-center gap-3 border-b border-line bg-surface px-3 lg:h-24 lg:px-4">
            <div class="skeleton size-9 shrink-0 rounded-full max-sm:hidden"></div>
            <div class="flex-1 space-y-2">
                <div class="skeleton h-4 w-1/3"></div>
                <div class="skeleton h-3 w-1/2"></div>
            </div>
        </div>
        <div class="flex min-h-0 flex-1 flex-col justify-end gap-3 overflow-hidden px-4 py-4">
            <div class="skeleton h-12 w-2/3 max-w-sm self-start rounded-lg"></div>
            <div class="skeleton h-9 w-1/2 max-w-xs self-end rounded-lg"></div>
            <div class="skeleton h-16 w-3/4 max-w-md self-start rounded-lg"></div>
            <div class="skeleton h-9 w-2/5 max-w-xs self-end rounded-lg"></div>
        </div>
        <div class="flex h-[7.5rem] shrink-0 items-end border-t border-line bg-surface p-3 lg:h-[6.5rem]">
            <div class="skeleton h-11 w-full rounded-lg"></div>
        </div>
    @endif
</div>
