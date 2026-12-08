@props(['count'])

<span data-unread-badge data-testid="card-unread" class="min-w-5 shrink-0 rounded-full bg-accent px-1.5 text-center tabular-nums text-xs font-semibold text-accent-foreground"><span aria-hidden="true">{{ $count > 99 ? '99+' : $count }}</span><span class="sr-only">mensagens não lidas: {{ $count }}</span></span>
