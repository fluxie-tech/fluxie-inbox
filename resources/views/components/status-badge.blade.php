@props(['status' => null, 'tone' => null, 'wrap' => false, 'iconOnlyNarrow' => false])

@php
    // O tom vem do enum (`tone()`, fonte única) ou é passado à mão para o que não é enum (SLA, ativo/inativo...). O texto: o slot, senão o `label()` do enum.
    $tone ??= $status?->tone();

    if ($tone === null) {
        throw new \InvalidArgumentException('x-status-badge: informe `status` ou `tone`.');
    }

    $classes = match ($tone) {
        'neutral' => 'bg-canvas text-ink-2 ring-1 ring-line',
        'bot' => 'bg-bot/10 text-bot',
        'ok' => 'bg-ok/10 text-ok',
        'warn' => 'bg-warn-soft text-warn',
        'danger' => 'bg-danger/10 text-danger',
        'accent' => 'bg-accent-soft text-accent-content',
        default => throw new \InvalidArgumentException('x-status-badge: tom desconhecido "'.$tone.'".'),
    };
@endphp

{{-- Nunca só cor: o texto sempre existe; o ponto é decorativo. `wrap` deixa o rótulo quebrar linha dentro da coluna (o ponto fica na 1ª linha). --}}
<span data-status-tone="{{ $tone }}" {{ $attributes->class(['inline-flex gap-1.5 px-2 py-0.5 text-xs font-medium', $wrap ? 'items-start text-left whitespace-normal rounded-md' : 'items-center whitespace-nowrap rounded-full', $classes]) }}>
    <span aria-hidden="true" @class(['mt-1' => $wrap, 'size-1.5 shrink-0 rounded-full bg-current', '@max-xs:hidden' => $iconOnlyNarrow && $status])></span>
    @if ($iconOnlyNarrow)
        @if ($status)
            <flux:icon :icon="$status->icon()" variant="micro" class="size-3 shrink-0 @xs:hidden" aria-hidden="true" />
        @endif
        {{-- Num contêiner estreito (abaixo de @xs, 320 px) só o ícone do estado fica à vista (nunca só a cor); o nome continua para o leitor de tela e no `title` de quem usa. --}}
        <span class="@max-xs:sr-only">{{ $slot->isEmpty() ? $status?->label() : $slot }}</span>
    @else
        {{ $slot->isEmpty() ? $status?->label() : $slot }}
    @endif
</span>
