@props(['icon' => 'inbox', 'title', 'description' => null, 'compact' => false, 'action' => null])

<div data-empty-state {{ $attributes->class(['flex flex-col items-center text-center', $compact ? 'gap-2 px-6 py-4' : 'gap-3 p-8']) }}>
    @if ($compact)
        <flux:icon :name="$icon" class="size-6 text-ink-3" />
    @else
        {{-- Dois balões de conversa; a prop icon só vale no compacto. --}}
        <svg aria-hidden="true" viewBox="0 0 96 96" fill="none" stroke-width="2" stroke-linejoin="round" class="size-24 shrink-0 stroke-line-strong">
            <path d="M12 18a6 6 0 0 1 6-6h40a6 6 0 0 1 6 6v26a6 6 0 0 1-6 6H34l-12 10v-10h-4a6 6 0 0 1-6-6V18Z" class="fill-accent-soft" />
            <path d="M44 48v6a6 6 0 0 0 6 6h14l12 10V60h2a6 6 0 0 0 6-6V32a6 6 0 0 0-6-6H68" class="fill-surface" />
            <path d="M24 26h28M24 36h18" stroke-linecap="round" />
        </svg>
    @endif
    <p class="{{ $compact ? 'text-sm' : 'text-base' }} font-semibold text-ink">{{ $title }}</p>
    @if ($description)
        {{-- ink-2 passa 4,5:1 sobre canvas e surface nos dois temas (ThemeTokensTest). --}}
        <p class="max-w-xs text-sm text-ink-2">{{ $description }}</p>
    @endif
    @if ($action && ! $action->isEmpty())
        <div data-empty-state-action class="mt-1">{{ $action }}</div>
    @endif
</div>
