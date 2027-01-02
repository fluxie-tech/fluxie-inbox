@props(['code', 'name'])

@php
    ['icon' => $icon, 'tone' => $tone] = \App\Enums\AuditFamily::mark($code);
@endphp

{{-- Coluna Ação da Auditoria: o nome diz tudo; o ícone e a cor da família são decorativos (significado de cada cor no DESIGN.md). --}}
<span class="inline-flex items-center gap-2 text-sm text-ink">
    <span aria-hidden="true" @class([
        'inline-flex size-[26px] shrink-0 items-center justify-center rounded-sm',
        match ($tone) {
            'accent' => 'bg-accent-soft text-accent-content',
            'bot' => 'bg-bot-soft text-bot',
            'read' => 'bg-read-soft text-read',
            'danger' => 'bg-danger-soft text-danger',
            'warn' => 'bg-warn-soft text-warn',
            'neutral' => 'bg-muted text-ink-2',
        },
    ])><flux:icon :icon="$icon" variant="outline" class="size-4" /></span>
    <span class="min-w-0 break-words">{{ $name }}</span>
</span>
