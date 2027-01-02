{{-- Resumo da fila quando não há conversa aberta. Recebe do componente `$summary` (`waiting`, `mine`, `nearest`). --}}
@php
    $nearest = $summary['nearest'];
@endphp
<div wire:key="conversation-summary" data-testid="queue-summary" class="grid flex-1 place-items-center p-6">
    <div class="w-full max-w-sm space-y-4 text-center">
        <div class="flex items-center justify-center gap-8 text-sm text-ink-2">
            <p>Para assumir <span data-testid="summary-waiting" class="ms-1 tabular-nums text-base font-semibold text-ink">{{ $summary['waiting'] }}</span></p>
            <p title="Esperam a sua resposta">Minhas <span data-testid="summary-mine" class="ms-1 tabular-nums text-base font-semibold text-ink">{{ $summary['mine'] }}</span><span class="sr-only"> {{ $summary['mine'] === 1 ? 'espera' : 'esperam' }} a sua resposta</span></p>
        </div>

        @if ($nearest)
            <flux:button data-testid="summary-nearest" variant="filled" class="h-auto! w-full justify-start! py-2!" wire:click="select({{ $nearest->id }})">
                <span class="flex min-w-0 flex-col items-start gap-0.5 text-start">
                    <span class="text-xs text-ink-3">Próximo a atender</span>
                    <span class="max-w-full truncate text-sm text-ink"><span class="font-mono">{{ $nearest->protocol }}</span> · {{ $nearest->contact->label() }}</span>
                    <span class="text-xs {{ $nearest->sla_due_at->isPast() ? 'text-danger' : 'text-ink-2' }}">{{ $nearest->sla_due_at->isPast() ? 'Venceu ' : 'Responder até ' }}{{ app(\App\Services\Inbox\BusinessHours::class)->whenLabel($nearest->sla_due_at, now()) }}</span>
                </span>
            </flux:button>
        @endif

        <p class="text-sm text-ink-3">Escolha uma conversa à esquerda.</p>
    </div>
</div>
